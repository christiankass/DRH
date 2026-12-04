<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Payroll\Models\PaymentBatch;
use App\Modules\Payroll\Models\PaymentRecord;
use App\Modules\Payroll\Models\PayrollRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Paiements (RG012) : lots par mode de paiement issus d'une paie approuvée, validés par une
 * autre personne que leur préparateur, export du fichier pour la banque ou l'opérateur,
 * enregistrement des retours. Une ligne de paie n'est payée qu'une fois.
 */
class PaymentBatchController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('payroll.view');
        $data = $request->validate(['payroll_run_id' => ['nullable', 'uuid']]);
        $batches = PaymentBatch::query()->with('run.period')->when($data['payroll_run_id'] ?? null, fn ($q, $id) => $q->where('payroll_run_id', $id))
            ->orderByDesc('created_at')->limit(200)->get();

        return response()->json(['data' => $batches->map(fn ($b) => $this->present($b))->values()]);
    }

    public function show(string $id): JsonResponse
    {
        $this->authorize('payroll.view');
        $batch = $this->find($id);
        $records = PaymentRecord::query()->with('item.employee.person')->where('payment_batch_id', $batch->id)->get();

        return response()->json(['data' => $this->present($batch) + ['records' => $records->map(fn (PaymentRecord $r) => [
            'id' => $r->id, 'employee' => $r->item?->employee?->summary(), 'amount' => $r->amount, 'currency' => $r->currency,
            'status' => $r->status, 'external_reference' => $r->external_reference, 'failure_reason' => $r->failure_reason,
            'paid_at' => $r->paid_at?->toIso8601String(),
        ])->values()]]);
    }

    /** Prépare un lot par mode de paiement pour les lignes pas encore payées. */
    public function generate(string $runId): JsonResponse
    {
        $this->authorize('payroll.close');
        $run = PayrollRun::query()->with('period')->findOrFail($runId);
        if (! in_array($run->status, ['approved', 'closed'], true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        $rows = DB::table('payroll_run_items as i')
            ->leftJoin('employee_payment_methods as m', fn ($j) => $j->on('m.employee_id', '=', 'i.employee_id')->where('m.is_default', true)->whereNull('m.valid_to'))
            ->where('i.payroll_run_id', $run->id)->whereNotIn('i.status', ['excluded', 'cancelled'])->where('i.net_amount', '>', 0)
            ->whereNotExists(fn ($q) => $q->from('payment_records as p')->whereColumn('p.payroll_run_item_id', 'i.id')->whereIn('p.status', ['pending', 'paid']))
            ->get(['i.id as item_id', 'i.net_amount', 'i.currency', 'm.id as method_id', 'm.method', 'm.provider_name']);
        $missing = $rows->whereNull('method_id')->count();
        $created = [];
        DB::transaction(function () use ($rows, $run, &$created) {
            foreach ($rows->whereNotNull('method_id')->groupBy(fn ($r) => $r->method.'|'.($r->provider_name ?? '')) as $group) {
                $first = $group->first();
                $count = PaymentBatch::query()->where('payroll_run_id', $run->id)->count() + 1;
                $batch = PaymentBatch::create([
                    'payroll_run_id' => $run->id, 'batch_number' => sprintf('PAY-%s-%d-%02d', $run->period->code, $run->run_number, $count),
                    'method' => $first->method, 'provider_name' => $first->provider_name, 'currency' => $run->currency,
                    'total_amount' => round($group->sum(fn ($r) => (float) $r->net_amount), 2), 'record_count' => $group->count(),
                    'status' => 'prepared', 'prepared_by' => $this->tenant()->userId(),
                ]);
                foreach ($group as $r) {
                    PaymentRecord::create(['payment_batch_id' => $batch->id, 'payroll_run_item_id' => $r->item_id,
                        'employee_payment_method_id' => $r->method_id, 'amount' => $r->net_amount, 'currency' => $r->currency, 'status' => 'pending']);
                }
                $created[] = $batch->id;
            }
        });
        $this->audit()->log('generate_payments', 'payment_batches', null, newValues: ['run' => $run->id, 'batches' => count($created)]);

        return response()->json(['data' => ['batches' => PaymentBatch::query()->whereIn('id', $created)->get()->map(fn ($b) => $this->present($b))->values(),
            'without_payment_method' => $missing]]);
    }

    public function approve(string $id): JsonResponse
    {
        $this->authorize('payroll.close');
        $batch = $this->find($id);
        if ($batch->status !== 'prepared') {
            throw ApiException::make('invalid_transition', 409);
        }
        if ($batch->prepared_by === $this->tenant()->userId()) {
            throw ApiException::make('same_requester', 403);
        }
        $batch->update(['status' => 'approved', 'approved_by' => $this->tenant()->userId()]);
        $this->audit()->log('approve', 'payment_batches', $batch->id);

        return response()->json(['data' => $this->present($batch->fresh())]);
    }

    public function cancel(string $id): JsonResponse
    {
        $this->authorize('payroll.close');
        $batch = $this->find($id);
        if (! in_array($batch->status, ['prepared', 'approved'], true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        DB::transaction(function () use ($batch) {
            PaymentRecord::query()->where('payment_batch_id', $batch->id)->where('status', 'pending')->update(['status' => 'cancelled']);
            $batch->update(['status' => 'cancelled']);
        });

        return response()->json(['data' => $this->present($batch->fresh())]);
    }

    /** Fichier CSV pour la banque ou l'opérateur (numéros de compte déchiffrés, export journalisé). */
    public function export(string $id): StreamedResponse
    {
        $this->authorize('payroll.close');
        $batch = $this->find($id);
        if (! in_array($batch->status, ['approved', 'sent'], true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        $rows = DB::table('payment_records as r')->join('payroll_run_items as i', 'i.id', '=', 'r.payroll_run_item_id')
            ->join('employees as e', 'e.id', '=', 'i.employee_id')->join('people as p', 'p.id', '=', 'e.person_id')
            ->leftJoin('employee_payment_methods as m', 'm.id', '=', 'r.employee_payment_method_id')
            ->where('r.payment_batch_id', $batch->id)->where('r.status', 'pending')->orderBy('p.last_name')
            ->get(['r.id', 'e.employee_number', 'p.last_name', 'p.middle_name', 'p.first_name', 'm.account_holder_name', 'm.account_number_encrypted', 'm.provider_name', 'r.amount', 'r.currency']);
        $lines = [['record_id', 'employee_number', 'beneficiary', 'provider', 'account', 'amount', 'currency', 'reference']];
        foreach ($rows as $r) {
            $lines[] = [$r->id, $r->employee_number, $r->account_holder_name ?: trim(mb_strtoupper($r->last_name).' '.$r->middle_name.' '.$r->first_name),
                $r->provider_name, $r->account_number_encrypted ? Crypt::decryptString($r->account_number_encrypted) : '',
                number_format((float) $r->amount, 2, '.', ''), $r->currency, $batch->batch_number];
        }
        $csv = implode("\n", array_map(fn ($l) => implode(';', array_map(fn ($v) => '"'.str_replace('"', '""', (string) $v).'"', $l)), $lines))."\n";
        $batch->update(['file_checksum' => hash('sha256', $csv), 'status' => 'sent', 'sent_at' => $batch->sent_at ?? now()]);
        $this->audit()->log('export', 'payment_batches', $batch->id, newValues: ['records' => count($rows)], sensitive: true);

        return response()->streamDownload(fn () => print ($csv), $batch->batch_number.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Retour de la banque : tout payé, ou ligne par ligne (référence, échec et motif). */
    public function confirm(Request $request, string $id): JsonResponse
    {
        $this->authorize('payroll.close');
        $batch = $this->find($id);
        if (! in_array($batch->status, ['sent', 'partially_failed'], true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        $data = $request->validate([
            'all_paid' => ['sometimes', 'boolean'],
            'records' => ['sometimes', 'array', 'max:5000'],
            'records.*.id' => ['required', 'uuid'],
            'records.*.status' => ['required', Rule::in(['paid', 'failed', 'returned'])],
            'records.*.external_reference' => ['nullable', 'string', 'max:100'],
            'records.*.failure_reason' => ['nullable', 'string', 'max:500', 'required_if:records.*.status,failed,returned'],
        ]);
        DB::transaction(function () use ($batch, $data) {
            foreach ($data['records'] ?? [] as $r) {
                PaymentRecord::query()->where('payment_batch_id', $batch->id)->where('id', $r['id'])->update([
                    'status' => $r['status'], 'external_reference' => $r['external_reference'] ?? null,
                    'failure_reason' => $r['failure_reason'] ?? null, 'paid_at' => $r['status'] === 'paid' ? now() : null, 'updated_at' => now(),
                ]);
            }
            if ($data['all_paid'] ?? false) {
                PaymentRecord::query()->where('payment_batch_id', $batch->id)->where('status', 'pending')->update(['status' => 'paid', 'paid_at' => now(), 'updated_at' => now()]);
            }
            $counts = PaymentRecord::query()->where('payment_batch_id', $batch->id)->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
            $failed = ($counts['failed'] ?? 0) + ($counts['returned'] ?? 0);
            $pending = $counts['pending'] ?? 0;
            $status = $pending > 0 ? ($failed ? 'partially_failed' : 'sent') : ($failed ? (($counts['paid'] ?? 0) ? 'partially_failed' : 'failed') : 'confirmed');
            $batch->update(['status' => $status, 'confirmed_at' => $status === 'confirmed' ? now() : null]);
        });
        $this->audit()->log('confirm', 'payment_batches', $batch->id);

        return $this->show($batch->id);
    }

    private function find(string $id): PaymentBatch
    {
        if (! Str::isUuid($id)) {
            throw ApiException::make('not_found', 404);
        }

        return PaymentBatch::query()->with('run.period')->findOrFail($id);
    }

    private function present(PaymentBatch $b): array
    {
        return ['id' => $b->id, 'batch_number' => $b->batch_number, 'payroll_run_id' => $b->payroll_run_id,
            'run' => $b->run ? ['id' => $b->run->id, 'label' => ($b->run->period?->code ?? '').' #'.$b->run->run_number] : null,
            'method' => $b->method, 'provider_name' => $b->provider_name, 'currency' => $b->currency, 'total_amount' => $b->total_amount,
            'record_count' => $b->record_count, 'status' => $b->status, 'file_checksum' => $b->file_checksum,
            'sent_at' => $b->sent_at?->toIso8601String(), 'confirmed_at' => $b->confirmed_at?->toIso8601String(),
            'can_approve' => $b->status === 'prepared' && $b->prepared_by !== $this->tenant()->userId(), 'label' => $b->batch_number];
    }
}
