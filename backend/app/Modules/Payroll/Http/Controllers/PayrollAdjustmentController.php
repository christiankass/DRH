<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Payroll\Models\PayrollAdjustment;
use App\Modules\Payroll\Models\PayrollPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Régularisations (§4.2.E) : rappels, corrections, trop-perçus, primes exceptionnelles et
 * avances. Seul moyen de corriger une paie clôturée : la correction s'applique sur une
 * période ouverte ultérieure, justifiée, puis approuvée par une autre personne que le demandeur.
 */
class PayrollAdjustmentController extends CrudController
{
    protected function model(): string
    {
        return PayrollAdjustment::class;
    }

    protected function table(): string
    {
        return 'payroll_adjustments';
    }

    protected function viewPermission(): string
    {
        return 'payroll.view';
    }

    protected function managePermission(): string
    {
        return 'payroll.prepare';
    }

    protected function hasCode(): bool
    {
        return false;
    }

    protected function i18nFields(): array
    {
        return [];
    }

    protected function sensitive(): bool
    {
        return true;
    }

    protected function query(Request $request): Builder
    {
        $request->validate(['employee_id' => ['nullable', 'uuid'], 'target_period_id' => ['nullable', 'uuid'], 'status' => ['nullable', Rule::in(PayrollAdjustment::STATUSES)]]);

        return PayrollAdjustment::query()->with(['employee.person', 'component', 'period'])
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('target_period_id'), fn ($q, $id) => $q->where('target_period_id', $id))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByRaw("status = 'requested' DESC")->orderByDesc('created_at');
    }

    protected function editable(Model $model): bool
    {
        return $model->status === 'requested';
    }

    protected function rules(?Model $model): array
    {
        $p = $model ? 'sometimes' : 'required';

        return [
            'employee_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('employees', true)],
            'payroll_component_id' => [$p, 'uuid', $this->existsInOrg('payroll_components')],
            'origin_run_item_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('payroll_run_items')],
            'target_period_id' => [$p, 'uuid', $this->existsInOrg('payroll_periods')],
            'adjustment_type' => [$p, Rule::in(PayrollAdjustment::TYPES)],
            'amount' => [$p, 'numeric', 'not_in:0', 'between:-9999999999,9999999999'],
            'currency' => ['sometimes', 'nullable', 'string', 'size:3', Rule::exists('currencies', 'code')],
            'reason' => [$p, 'string', 'min:5', 'max:2000'],
            'supporting_document_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('documents')],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        $period = PayrollPeriod::query()->find($data['target_period_id'] ?? $model?->target_period_id);
        if ($period?->status !== 'open') {
            throw ApiException::make('validation_failed', 422, ['target_period_id' => [__('api.errors.period_not_open')]]);
        }
        $data['currency'] ??= $model?->currency ?? DB::table('organizations')->where('id', $this->tenant()->organizationId())->value('default_currency');

        return $model ? $data : $data + ['status' => 'requested', 'requested_by' => $this->tenant()->userId(), 'installments' => 1];
    }

    public function approve(string $id): JsonResponse
    {
        return $this->decide($id, 'approved');
    }

    public function reject(Request $request, string $id): JsonResponse
    {
        $request->validate(['comment' => ['required', 'string', 'max:2000']]);

        return $this->decide($id, 'rejected');
    }

    private function decide(string $id, string $status): JsonResponse
    {
        $this->authorize('payroll.approve');
        $adjustment = $this->find($id);
        if ($adjustment->status !== 'requested') {
            throw ApiException::make('invalid_transition', 409);
        }
        if ($adjustment->requested_by === $this->tenant()->userId()) {
            throw ApiException::make('same_requester', 403);
        }
        $adjustment->update(['status' => $status, 'approved_by' => $this->tenant()->userId(), 'approved_at' => now()]);
        $this->audit()->log($status === 'approved' ? 'approve' : 'reject', 'payroll_adjustments', $adjustment->id, newValues: ['comment' => request('comment')]);

        return response()->json(['data' => $this->present($adjustment->fresh())]);
    }

    public function cancel(string $id): JsonResponse
    {
        $this->authorize('payroll.prepare');
        $adjustment = $this->find($id);
        if (! in_array($adjustment->status, ['requested', 'approved'], true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        $adjustment->update(['status' => 'cancelled']);

        return response()->json(['data' => $this->present($adjustment->fresh())]);
    }

    protected function present(Model $a): array
    {
        /** @var PayrollAdjustment $a */
        return ['id' => $a->id, 'employee_id' => $a->employee_id, 'employee' => $a->employee?->summary(),
            'payroll_component_id' => $a->payroll_component_id, 'payroll_component' => self::ref($a->component),
            'target_period_id' => $a->target_period_id, 'target_period' => $a->period ? ['id' => $a->period->id, 'code' => $a->period->code, 'name_display' => $a->period->code] : null,
            'origin_run_item_id' => $a->origin_run_item_id, 'applied_run_item_id' => $a->applied_run_item_id,
            'adjustment_type' => $a->adjustment_type, 'amount' => $a->amount, 'currency' => $a->currency, 'reason' => $a->reason,
            'supporting_document_id' => $a->supporting_document_id, 'status' => $a->status, 'approved_at' => $a->approved_at?->toIso8601String(),
            'editable' => $a->status === 'requested', 'can_approve' => $a->status === 'requested' && $a->requested_by !== $this->tenant()->userId(),
            'label' => ($a->component?->code ?? '').' – '.($a->employee?->person?->fullName() ?? '')];
    }
}
