<?php

namespace App\Modules\Career\Http\Controllers;

use App\Modules\Career\Models\EmploymentContract;
use App\Modules\Career\Services\ContractService;
use App\Modules\Core\Http\CrudController;
use App\Modules\Organization\Services\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Contrats et actes d'engagement (M05) : saisie, circuit de validation, fin, renouvellement. */
class ContractController extends CrudController
{
    protected function model(): string
    {
        return EmploymentContract::class;
    }

    protected function table(): string
    {
        return 'employment_contracts';
    }

    protected function viewPermission(): string
    {
        return 'contracts.view';
    }

    protected function managePermission(): string
    {
        return 'contracts.manage';
    }

    protected function hasCode(): bool
    {
        return false;
    }

    protected function i18nFields(): array
    {
        return [];
    }

    protected function query(Request $request): Builder
    {
        $request->validate([
            'employee_id' => ['nullable', 'uuid'], 'status' => ['nullable', Rule::in(EmploymentContract::STATUSES)],
            'contract_type_id' => ['nullable', 'uuid'], 'expiring' => ['nullable', 'boolean'],
        ]);
        $days = (int) app(Settings::class)->get('contracts.expiry_warning_days', 60);

        return EmploymentContract::query()->with(['employee.person', 'type', 'position', 'grade'])
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('contract_type_id'), fn ($q, $id) => $q->where('contract_type_id', $id))
            ->when($request->boolean('expiring'), fn ($q) => $q->whereIn('status', ['active', 'suspended'])->whereNotNull('end_date')
                ->where('end_date', '<=', now()->addDays($days)->toDateString())->orderBy('end_date'))
            ->orderByDesc('start_date');
    }

    protected function editable(Model $model): bool
    {
        return in_array($model->status, ['draft', 'pending_approval'], true);
    }

    protected function rules(?Model $model): array
    {
        $p = $model ? 'sometimes' : 'required';

        return [
            'employee_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('employees', true)],
            'contract_type_id' => [$p, 'uuid', $this->existsInOrg('contract_types')],
            'reference_number' => [$p, 'string', 'max:100', Rule::unique('employment_contracts', 'reference_number')
                ->where('organization_id', $this->tenant()->organizationId())->ignore($model?->getKey())],
            'start_date' => [$p, 'date'],
            'end_date' => ['sometimes', 'nullable', 'date', 'after_or_equal:start_date'],
            'probation_end_date' => ['sometimes', 'nullable', 'date', 'after_or_equal:start_date'],
            'position_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('positions', true)],
            'job_grade_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('job_grades')],
            'weekly_hours' => ['sometimes', 'nullable', 'numeric', 'gt:0', 'max:168'],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        app(ContractService::class)->checkDates($data, $model);

        return $model ? $data : $data + ['status' => 'draft', 'created_by' => $this->tenant()->userId()];
    }

    public function action(Request $request, string $id, string $action, ContractService $service): JsonResponse
    {
        $this->authorize($action === 'approve' ? 'careers.approve' : 'contracts.manage');
        $contract = $this->find($id);
        $data = $request->validate([
            'end_date' => ['nullable', 'date', 'after_or_equal:'.$contract->start_date->toDateString()],
            'termination_reason' => [$action === 'terminate' ? 'required' : 'nullable', 'string', 'max:2000'],
        ]);
        $service->transition($contract, $action, $data);
        $this->audit()->log(in_array($action, ['approve'], true) ? 'approve' : 'update', 'employment_contracts', $contract->id, newValues: ['action' => $action]);

        return response()->json(['data' => $this->present($contract->fresh())]);
    }

    public function renew(Request $request, string $id, ContractService $service): JsonResponse
    {
        $this->authorize('contracts.manage');
        $contract = $this->find($id);
        $data = $request->validate([
            'reference_number' => ['required', 'string', 'max:100', Rule::unique('employment_contracts', 'reference_number')->where('organization_id', $this->tenant()->organizationId())],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'contract_type_id' => ['nullable', 'uuid', $this->existsInOrg('contract_types')],
        ]);
        $renewal = $service->renew($contract, $data);

        return response()->json(['data' => $this->present($renewal->fresh())], 201);
    }

    protected function present(Model $c): array
    {
        /** @var EmploymentContract $c */
        $c->loadMissing(['employee.person', 'type', 'position', 'grade']);

        return [
            'id' => $c->id,
            'reference_number' => $c->reference_number,
            'employee' => $c->employee?->summary(),
            'employee_id' => $c->employee_id,
            'contract_type' => self::ref($c->type),
            'contract_type_id' => $c->contract_type_id,
            'start_date' => $c->start_date?->toDateString(),
            'end_date' => $c->end_date?->toDateString(),
            'probation_end_date' => $c->probation_end_date?->toDateString(),
            'position' => self::ref($c->position, 'title'),
            'position_id' => $c->position_id,
            'job_grade' => self::ref($c->grade),
            'job_grade_id' => $c->job_grade_id,
            'weekly_hours' => $c->weekly_hours,
            'previous_contract_id' => $c->previous_contract_id,
            'status' => $c->status,
            'termination_reason' => $c->termination_reason,
            'approved_at' => $c->approved_at?->toIso8601String(),
            'editable' => $this->editable($c),
        ];
    }
}
