<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Payroll\Models\PayrollPeriod;
use App\Modules\Payroll\Models\PayrollSyncWaiver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Périodes de paie : ouverte (saisie des variables), verrouillée (plus de saisie), clôturée
 * par la paie normale. Contrôles préalables à la clôture : synchronisation des serveurs Edge,
 * corrections de présence et heures supplémentaires en attente (RG016).
 */
class PayrollPeriodController extends CrudController
{
    protected function model(): string
    {
        return PayrollPeriod::class;
    }

    protected function table(): string
    {
        return 'payroll_periods';
    }

    protected function viewPermission(): string
    {
        return 'payroll.view';
    }

    protected function managePermission(): string
    {
        return 'payroll.prepare';
    }

    protected function codeMax(): int
    {
        return 20;
    }

    protected function i18nFields(): array
    {
        return [];
    }

    protected function query(Request $request): Builder
    {
        return PayrollPeriod::query()->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))->orderByDesc('period_start');
    }

    protected function editable(Model $model): bool
    {
        return $model->status === 'open';
    }

    protected function inUse(Model $model): bool
    {
        return DB::table('payroll_runs')->where('payroll_period_id', $model->getKey())->exists();
    }

    protected function rules(?Model $model): array
    {
        $p = $model ? 'sometimes' : 'required';

        return [
            'frequency' => ['sometimes', Rule::in(['monthly', 'off_cycle'])],
            'period_start' => [$p, 'date'],
            'period_end' => [$p, 'date', 'after_or_equal:period_start'],
            'payment_date' => ['sometimes', 'nullable', 'date'],
            'attendance_cutoff_date' => ['sometimes', 'nullable', 'date'],
        ];
    }

    public function store(Request $request): JsonResponse
    {
        try {
            return parent::store($request);
        } catch (QueryException $e) {
            throw str_contains($e->getMessage(), 'exclusion') || str_contains($e->getMessage(), '23P01') ? ApiException::make('period_overlap', 409) : $e;
        }
    }

    public function lock(string $id): JsonResponse
    {
        return $this->transition($id, 'open', 'locked');
    }

    public function unlock(string $id): JsonResponse
    {
        return $this->transition($id, 'locked', 'open');
    }

    private function transition(string $id, string $from, string $to): JsonResponse
    {
        $this->authorize('payroll.prepare');
        $period = $this->find($id);
        if ($period->status !== $from) {
            throw ApiException::make('invalid_transition', 409);
        }
        $period->update(['status' => $to]);
        $this->audit()->log($to === 'locked' ? 'lock' : 'unlock', 'payroll_periods', $period->id);

        return response()->json(['data' => $this->present($period->fresh())]);
    }

    /** Contrôles préalables à la clôture. */
    public function readiness(string $id): JsonResponse
    {
        $this->authorize('payroll.view');
        $period = $this->find($id);

        return response()->json(['data' => self::readinessOf($period)]);
    }

    public static function readinessOf(PayrollPeriod $period): array
    {
        $row = DB::table('v_payroll_period_readiness')->where('payroll_period_id', $period->id)->first();
        $nodes = DB::select('select edge_node_id, code, last_synced_until from payroll_period_unsynced_nodes(?)', [$period->id]);
        $waivers = DB::table('payroll_sync_waivers as w')->join('edge_nodes as n', 'n.id', '=', 'w.edge_node_id')
            ->where('w.payroll_period_id', $period->id)->get(['w.id', 'n.code', 'w.reason', 'w.approved_at']);

        return [
            'unsynced_edge_nodes' => array_map(fn ($n) => ['id' => $n->edge_node_id, 'code' => $n->code, 'last_synced_until' => $n->last_synced_until], $nodes),
            'pending_attendance_adjustments' => (int) ($row->pending_attendance_adjustments ?? 0),
            'pending_overtime' => (int) ($row->pending_overtime ?? 0),
            'waivers' => $waivers->all(),
            'ready' => ! $nodes,
        ];
    }

    /** Dérogation justifiée pour un serveur Edge qui n'a pas pu tout transmettre (panne, site inaccessible). */
    public function waive(Request $request, string $id): JsonResponse
    {
        $this->authorize('payroll.close');
        $period = $this->find($id);
        $data = $request->validate([
            'edge_node_id' => ['required', 'uuid', $this->existsInOrg('edge_nodes'),
                Rule::unique('payroll_sync_waivers')->where('payroll_period_id', $period->id)],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
        ]);
        $waiver = PayrollSyncWaiver::create($data + ['payroll_period_id' => $period->id, 'approved_by' => $this->tenant()->userId(), 'approved_at' => now()]);
        $this->audit()->log('waive_sync', 'payroll_sync_waivers', $waiver->id, newValues: $data);

        return response()->json(['data' => self::readinessOf($period)], 201);
    }

    protected function present(Model $p): array
    {
        /** @var PayrollPeriod $p */
        return ['id' => $p->id, 'code' => $p->code, 'frequency' => $p->frequency, 'period_start' => $p->period_start?->toDateString(),
            'period_end' => $p->period_end?->toDateString(), 'payment_date' => $p->payment_date?->toDateString(),
            'attendance_cutoff_date' => $p->attendance_cutoff_date?->toDateString(), 'status' => $p->status,
            'closed_at' => $p->closed_at?->toIso8601String(), 'editable' => $p->status === 'open', 'label' => $p->code];
    }
}
