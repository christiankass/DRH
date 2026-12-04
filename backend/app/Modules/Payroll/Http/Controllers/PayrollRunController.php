<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Payroll\Models\PayrollApproval;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\Payroll\Models\PayrollRunItem;
use App\Modules\Payroll\Services\PayrollEngine;
use App\Modules\Payroll\Services\PayrollWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Exécutions de paie : création, calcul (idempotent : un recalcul remplace le précédent),
 * soumission, validations successives, renvoi, rejet, clôture et annulation (RG008, RG009, RG016).
 */
class PayrollRunController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('payroll.view');
        $data = $request->validate(['payroll_period_id' => ['nullable', 'uuid'], 'status' => ['nullable', Rule::in(PayrollRun::STATUSES)]]);
        $page = PayrollRun::query()->with('period')
            ->when($data['payroll_period_id'] ?? null, fn ($q, $id) => $q->where('payroll_period_id', $id))
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('created_at')->paginate(min(max((int) $request->query('per_page', 50), 1), 200));

        return response()->json([
            'data' => $page->getCollection()->map(fn (PayrollRun $r) => $this->present($r, false))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $this->authorize('payroll.view');
        $this->audit()->log('view', 'payroll_runs', $id, sensitive: true);

        return response()->json(['data' => $this->present($this->find($id), true)]);
    }

    /** Une seule paie normale active par période ; les autres types peuvent être multiples. */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('payroll.prepare');
        $data = $request->validate([
            'payroll_period_id' => ['required', 'uuid', Rule::exists('payroll_periods', 'id')->where('organization_id', $this->tenant()->organizationId())],
            'run_type' => ['required', Rule::in(PayrollRun::TYPES)],
            'department_id' => ['nullable', 'uuid'],
            'employee_ids' => ['nullable', 'array', 'max:500'],
            'employee_ids.*' => ['uuid'],
            'employee_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $period = PayrollPeriod::query()->findOrFail($data['payroll_period_id']);
        if ($period->status === 'closed' && $data['run_type'] !== 'simulation') {
            throw ApiException::make('period_closed', 409);
        }
        if ($data['run_type'] === 'regular' && PayrollRun::query()->where('payroll_period_id', $period->id)->where('run_type', 'regular')
            ->where('status', '<>', 'cancelled')->exists()) {
            throw ApiException::make('run_exists', 409);
        }
        $employees = array_values(array_filter([...($data['employee_ids'] ?? []), $data['employee_id'] ?? null]));
        if (in_array($data['run_type'], ['supplementary', 'final_settlement'], true) && ! $employees) {
            throw ApiException::make('validation_failed', 422, ['employee_id' => [__('validation.required', ['attribute' => __('validation.attributes.employee_id')])]]);
        }
        $run = PayrollRun::create([
            'payroll_period_id' => $period->id, 'run_type' => $data['run_type'], 'status' => 'draft',
            'run_number' => (int) PayrollRun::query()->where('payroll_period_id', $period->id)->max('run_number') + 1,
            'scope' => array_filter(['department_ids' => isset($data['department_id']) ? [$data['department_id']] : null, 'employee_ids' => $employees ?: null]),
            'prepared_by' => $this->tenant()->userId(), 'notes' => $data['notes'] ?? null,
            'currency' => DB::table('organizations')->where('id', $this->tenant()->organizationId())->value('default_currency'),
        ]);
        $this->audit()->log('create', 'payroll_runs', $run->id, newValues: ['run_type' => $run->run_type, 'period' => $period->code]);

        return response()->json(['data' => $this->present($run->fresh(), true)], 201);
    }

    public function calculate(string $id, PayrollEngine $engine): JsonResponse
    {
        $this->authorize('payroll.prepare');
        $run = $engine->calculate($this->find($id));
        $this->audit()->log('calculate', 'payroll_runs', $run->id, newValues: ['employees' => $run->employee_count, 'total_net' => $run->total_net]);

        return response()->json(['data' => $this->present($run, true)]);
    }

    public function submit(string $id, PayrollWorkflow $workflow): JsonResponse
    {
        $this->authorize('payroll.prepare');
        $run = $workflow->submit($this->find($id));
        $this->audit()->log('submit', 'payroll_runs', $run->id);

        return response()->json(['data' => $this->present($run->fresh(), true)]);
    }

    public function approve(Request $request, string $id, PayrollWorkflow $workflow): JsonResponse
    {
        return $this->decide($request, $id, 'approved', $workflow);
    }

    public function sendBack(Request $request, string $id, PayrollWorkflow $workflow): JsonResponse
    {
        return $this->decide($request, $id, 'returned', $workflow);
    }

    public function reject(Request $request, string $id, PayrollWorkflow $workflow): JsonResponse
    {
        return $this->decide($request, $id, 'rejected', $workflow);
    }

    private function decide(Request $request, string $id, string $decision, PayrollWorkflow $workflow): JsonResponse
    {
        $this->authorize('payroll.approve');
        $data = $request->validate(['comment' => [$decision === 'approved' ? 'nullable' : 'required', 'string', 'max:2000']]);
        $run = $workflow->decide($this->find($id), $decision, $data['comment'] ?? null);
        $this->audit()->log($decision, 'payroll_runs', $run->id, newValues: ['status' => $run->status]);

        return response()->json(['data' => $this->present($run, true)]);
    }

    public function close(string $id, PayrollWorkflow $workflow): JsonResponse
    {
        $this->authorize('payroll.close');
        $run = $workflow->close($this->find($id));
        $this->audit()->log('close', 'payroll_runs', $run->id);

        return response()->json(['data' => $this->present($run, true)]);
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $this->authorize('payroll.prepare');
        $run = $this->find($id);
        if (in_array($run->status, ['approved', 'closed', 'cancelled'], true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        $run->update(['status' => 'cancelled', 'notes' => trim(($run->notes ?? '')."\n".$request->input('comment', ''))]);
        $this->audit()->log('cancel', 'payroll_runs', $run->id);

        return response()->json(['data' => $this->present($run->fresh(), true)]);
    }

    /** Lignes de l'exécution (un futur bulletin par agent), avec anomalies. */
    public function items(Request $request, string $id): JsonResponse
    {
        $this->authorize('payroll.view');
        $run = $this->find($id);
        $page = PayrollRunItem::query()->with('employee.person')->where('payroll_run_id', $run->id)
            ->when($request->boolean('anomalies'), fn ($q) => $q->where('status', 'flagged'))
            ->when($request->query('q'), fn ($q, $s) => $q->whereHas('employee', fn ($e) => $e->where('employee_number', 'ilike', "%{$s}%")
                ->orWhereHas('person', fn ($p) => $p->where('last_name', 'ilike', "%{$s}%")->orWhere('first_name', 'ilike', "%{$s}%"))))
            ->orderByRaw("status = 'flagged' DESC")->orderBy('created_at')
            ->paginate(min(max((int) $request->query('per_page', 100), 1), 500));

        return response()->json([
            'data' => $page->getCollection()->map(fn (PayrollRunItem $i) => PayslipController::itemSummary($i))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    private function find(string $id): PayrollRun
    {
        if (! Str::isUuid($id)) {
            throw ApiException::make('not_found', 404);
        }

        return PayrollRun::query()->with('period')->findOrFail($id);
    }

    private function present(PayrollRun $r, bool $full): array
    {
        $user = $this->tenant()->userId();
        $out = [
            'id' => $r->id, 'payroll_period_id' => $r->payroll_period_id, 'period' => ['id' => $r->period?->id, 'code' => $r->period?->code,
                'period_start' => $r->period?->period_start?->toDateString(), 'period_end' => $r->period?->period_end?->toDateString(), 'status' => $r->period?->status],
            'run_number' => $r->run_number, 'run_type' => $r->run_type, 'status' => $r->status, 'currency' => $r->currency,
            'employee_count' => $r->employee_count, 'total_gross' => $r->total_gross, 'total_net' => $r->total_net,
            'total_employer_cost' => $r->total_employer_cost, 'calculated_at' => $r->calculated_at?->toIso8601String(),
            'approved_at' => $r->approved_at?->toIso8601String(), 'closed_at' => $r->closed_at?->toIso8601String(),
            'notes' => $r->notes, 'scope' => $r->scope, 'label' => ($r->period?->code ?? '').' #'.$r->run_number,
        ];
        if (! $full) {
            return $out;
        }
        $workflow = app(PayrollWorkflow::class);
        $current = $workflow->currentApprovals($r);
        $flagged = PayrollRunItem::query()->where('payroll_run_id', $r->id)->where('status', 'flagged')->count();
        $out += [
            'prepared_by' => DB::table('users')->where('id', $r->prepared_by)->value('display_name'),
            'approval_levels' => $workflow->levels(), 'approvals_done' => $current->count(),
            'approvals' => PayrollApproval::query()->where('payroll_run_id', $r->id)->orderBy('decided_at')->get()->map(fn ($a) => [
                'approval_level' => $a->approval_level, 'level_name' => $a->translate('level_name'), 'decision' => $a->decision, 'comment' => $a->comment,
                'actor' => DB::table('users')->where('id', $a->approver_user_id)->value('display_name'), 'decided_at' => $a->decided_at?->toIso8601String(),
            ])->values(),
            'flagged_count' => $flagged, 'inputs_checksum' => $r->inputs_checksum,
            'readiness' => $r->period ? PayrollPeriodController::readinessOf($r->period) : null,
            'can' => [
                'calculate' => in_array($r->status, ['draft', 'calculated'], true) && Gate::allows('payroll.prepare'),
                'submit' => $r->status === 'calculated' && $r->run_type !== 'simulation' && Gate::allows('payroll.prepare'),
                'decide' => $r->status === 'under_review' && Gate::allows('payroll.approve') && $r->prepared_by !== $user && ! $current->contains('approver_user_id', $user),
                'close' => $r->status === 'approved' && Gate::allows('payroll.close'),
                'cancel' => in_array($r->status, ['draft', 'calculated', 'under_review'], true) && Gate::allows('payroll.prepare'),
                'pay' => in_array($r->status, ['approved', 'closed'], true) && Gate::allows('payroll.close'),
            ],
        ];

        return $out;
    }
}
