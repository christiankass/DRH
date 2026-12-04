<?php

namespace App\Modules\Leave\Http\Controllers;

use App\Modules\Core\Http\CrudController;
use App\Modules\Leave\Models\LeaveType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Types de congés et permissions (D-CONG-1) : droits, décompte, conditions, circuit de validation. */
class LeaveTypeController extends CrudController
{
    protected function model(): string
    {
        return LeaveType::class;
    }

    protected function table(): string
    {
        return 'leave_types';
    }

    protected function viewPermission(): string
    {
        return 'leave.view';
    }

    protected function managePermission(): string
    {
        return 'leave.manage';
    }

    /** Les agents sans droit de consultation voient la liste courte des types actifs (portail). */
    public function index(Request $request): JsonResponse
    {
        if (Gate::allows('leave.view')) {
            return parent::index($request);
        }

        return response()->json(['data' => LeaveType::query()->where('is_active', true)->orderBy('code')->get()
            ->map(fn (LeaveType $t) => ['id' => $t->id, 'code' => $t->code, 'name_display' => $t->translate('name'), 'allows_half_day' => $t->allows_half_day,
                'requires_document' => $t->requires_document, 'tracks_balance' => $t->tracks_balance])->values()]);
    }

    protected function query(Request $request): Builder
    {
        return LeaveType::query()->with('workflow')->when($request->boolean('active_only'), fn ($q) => $q->where('is_active', true))
            ->when($request->query('category'), fn ($q, $c) => $q->where('category', $c))->orderBy('code');
    }

    protected function rules(?Model $model): array
    {
        $p = $model ? 'sometimes' : 'required';

        return [
            'category' => [$p, Rule::in(LeaveType::CATEGORIES)],
            'is_paid' => ['sometimes', 'boolean'],
            'tracks_balance' => ['sometimes', 'boolean'],
            'accrual_method' => ['sometimes', Rule::in(LeaveType::ACCRUAL)],
            'entitlement_days' => ['sometimes', 'nullable', 'numeric', 'between:0,366', 'required_if:accrual_method,annual_grant,monthly_accrual'],
            'day_count_method' => ['sometimes', Rule::in(['working_days', 'calendar_days'])],
            'max_carry_over_days' => ['sometimes', 'nullable', 'numeric', 'between:0,366'],
            'max_consecutive_days' => ['sometimes', 'nullable', 'numeric', 'between:0.5,366'],
            'min_service_months' => ['sometimes', 'nullable', 'integer', 'between:0,600'],
            'eligible_sex' => ['sometimes', 'nullable', Rule::in(['M', 'F'])],
            'requires_document' => ['sometimes', 'boolean'],
            'allows_half_day' => ['sometimes', 'boolean'],
            'workflow_definition_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('workflow_definitions', 'id')
                ->where('organization_id', $this->tenant()->organizationId())->where('subject_type', 'leave_request')],
            'valid_from' => ['sometimes', 'nullable', 'date'],
            'valid_to' => ['sometimes', 'nullable', 'date'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        if (array_key_exists('valid_from', $data) && $data['valid_from'] === null) {
            unset($data['valid_from']);
        }

        return $data;
    }

    protected function inUse(Model $model): bool
    {
        return DB::table('leave_requests')->where('leave_type_id', $model->getKey())->exists()
            || DB::table('leave_balance_movements')->where('leave_type_id', $model->getKey())->exists();
    }

    protected function present(Model $t): array
    {
        /** @var LeaveType $t */
        return [
            'id' => $t->id, 'code' => $t->code, 'name' => $t->name, 'name_display' => $t->translate('name'), 'category' => $t->category,
            'is_paid' => $t->is_paid, 'tracks_balance' => $t->tracks_balance, 'accrual_method' => $t->accrual_method,
            'entitlement_days' => $t->entitlement_days, 'day_count_method' => $t->day_count_method, 'max_carry_over_days' => $t->max_carry_over_days,
            'max_consecutive_days' => $t->max_consecutive_days, 'min_service_months' => $t->min_service_months, 'eligible_sex' => $t->eligible_sex,
            'requires_document' => $t->requires_document, 'allows_half_day' => $t->allows_half_day,
            'workflow_definition_id' => $t->workflow_definition_id, 'workflow_definition' => self::ref($t->workflow),
            'valid_from' => $t->valid_from?->toDateString(), 'valid_to' => $t->valid_to?->toDateString(), 'is_active' => $t->is_active,
        ];
    }
}
