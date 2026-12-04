<?php

namespace App\Modules\Leave\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Leave\Models\LeaveMovement;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Leave\Services\LeaveService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Soldes et registre des congés (RG013) : soldes calculés (vue leave_balances), mouvements
 * manuels justifiés, attribution annuelle des droits et clôture d'exercice (report, expiration).
 */
class LeaveBalanceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('leave.view');
        $data = $request->validate(['employee_id' => ['nullable', 'uuid'], 'leave_type_id' => ['nullable', 'uuid'],
            'year' => ['nullable', 'integer', 'between:2000,2100'], 'department_id' => ['nullable', 'uuid']]);

        return response()->json(['data' => self::balances($data + ['year' => (int) ($data['year'] ?? now()->year)])]);
    }

    public static function balances(array $filters): array
    {
        $locale = app()->getLocale();

        return DB::table('leave_balances as b')->join('leave_types as t', 't.id', '=', 'b.leave_type_id')
            ->join('v_employee_directory as d', 'd.employee_id', '=', 'b.employee_id')
            ->where('b.leave_year', $filters['year'])
            ->when($filters['employee_id'] ?? null, fn ($q, $id) => $q->where('b.employee_id', $id))
            ->when($filters['leave_type_id'] ?? null, fn ($q, $id) => $q->where('b.leave_type_id', $id))
            ->when($filters['department_id'] ?? null, fn ($q, $id) => $q->where('d.department_id', $id))
            ->orderBy('d.last_name')->orderBy('t.code')->limit(2000)
            ->get(['b.*', 't.code as type_code', DB::raw('i18n(t.name, '.DB::getPdo()->quote($locale).') as type_name'), 'd.employee_number', 'd.last_name', 'd.middle_name', 'd.first_name'])
            ->map(fn ($b) => [
                'employee' => ['id' => $b->employee_id, 'employee_number' => $b->employee_number,
                    'full_name' => trim(mb_strtoupper((string) $b->last_name).' '.$b->middle_name.' '.$b->first_name)],
                'leave_type' => ['id' => $b->leave_type_id, 'code' => $b->type_code, 'name_display' => $b->type_name],
                'leave_year' => (int) $b->leave_year, 'entitled_days' => (float) $b->entitled_days, 'carried_over_days' => (float) $b->carried_over_days,
                'taken_days' => (float) $b->taken_days, 'adjusted_days' => (float) $b->adjusted_days, 'balance_days' => (float) $b->balance_days,
            ])->values()->all();
    }

    public function movements(Request $request): JsonResponse
    {
        $this->authorize('leave.view');
        $data = $request->validate(['employee_id' => ['nullable', 'uuid'], 'leave_type_id' => ['nullable', 'uuid'], 'year' => ['nullable', 'integer']]);
        $page = LeaveMovement::query()->with(['employee.person', 'type'])
            ->when($data['employee_id'] ?? null, fn ($q, $id) => $q->where('employee_id', $id))
            ->when($data['leave_type_id'] ?? null, fn ($q, $id) => $q->where('leave_type_id', $id))
            ->when($data['year'] ?? null, fn ($q, $y) => $q->where('leave_year', $y))
            ->orderByDesc('created_at')->paginate(min(max((int) $request->query('per_page', 50), 1), 500));

        return response()->json([
            'data' => $page->getCollection()->map(fn (LeaveMovement $m) => [
                'id' => $m->id, 'employee' => $m->employee?->summary(), 'leave_type' => ['id' => $m->leave_type_id, 'code' => $m->type?->code, 'name_display' => $m->type?->translate('name')],
                'leave_year' => $m->leave_year, 'movement_type' => $m->movement_type, 'days' => $m->days, 'leave_request_id' => $m->leave_request_id,
                'effective_date' => $m->effective_date?->toDateString(), 'reason' => $m->reason, 'created_at' => $m->created_at?->toIso8601String(),
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    /** Mouvement manuel (dotation, ajustement justifié, report, expiration). Jamais de modification. */
    public function storeMovement(Request $request): JsonResponse
    {
        $this->authorize('leave.manage');
        $org = $this->tenant()->organizationId();
        $data = $request->validate([
            'employee_id' => ['required', 'uuid', Rule::exists('employees', 'id')->where('organization_id', $org)->whereNull('deleted_at')],
            'leave_type_id' => ['required', 'uuid', Rule::exists('leave_types', 'id')->where('organization_id', $org)],
            'leave_year' => ['required', 'integer', 'between:2000,2100'],
            'movement_type' => ['required', Rule::in(['grant', 'accrual', 'carry_over', 'expiry', 'adjustment'])],
            'days' => ['required', 'numeric', 'not_in:0', 'between:-366,366'],
            'effective_date' => ['nullable', 'date'],
            'reason' => ['required_if:movement_type,adjustment', 'nullable', 'string', 'max:2000'],
        ]);
        if (in_array($data['movement_type'], ['grant', 'accrual', 'carry_over'], true)) {
            $data['days'] = abs((float) $data['days']);
        } elseif ($data['movement_type'] === 'expiry') {
            $data['days'] = -abs((float) $data['days']);
        }
        $movement = LeaveMovement::create($data + ['effective_date' => $data['effective_date'] ?? now()->toDateString(), 'created_by' => $this->tenant()->userId()]);
        $this->audit()->log('create', 'leave_balance_movements', $movement->id, newValues: $data);

        return response()->json(['data' => ['id' => $movement->id, 'days' => $movement->days, 'movement_type' => $movement->movement_type]], 201);
    }

    public function grant(Request $request, LeaveService $service): JsonResponse
    {
        $this->authorize('leave.manage');
        $data = $request->validate([
            'leave_type_id' => ['required', 'uuid', Rule::exists('leave_types', 'id')->where('organization_id', $this->tenant()->organizationId())],
            'leave_year' => ['required', 'integer', 'between:2000,2100'],
            'days' => ['nullable', 'numeric', 'between:0.5,366'],
            'department_id' => ['nullable', 'uuid'],
        ]);
        $count = $service->grantYear(LeaveType::query()->findOrFail($data['leave_type_id']), (int) $data['leave_year'],
            isset($data['days']) ? (float) $data['days'] : null, $data['department_id'] ?? null);
        $this->audit()->log('grant', 'leave_balance_movements', null, newValues: $data + ['employees' => $count]);

        return response()->json(['data' => ['employees' => $count]]);
    }

    public function carryOver(Request $request, LeaveService $service): JsonResponse
    {
        $this->authorize('leave.manage');
        $data = $request->validate([
            'leave_type_id' => ['required', 'uuid', Rule::exists('leave_types', 'id')->where('organization_id', $this->tenant()->organizationId())],
            'from_year' => ['required', 'integer', 'between:2000,2100', 'lt:'.now()->year + 1],
        ]);
        $result = $service->carryOver(LeaveType::query()->findOrFail($data['leave_type_id']), (int) $data['from_year']);
        $this->audit()->log('carry_over', 'leave_balance_movements', null, newValues: $data + $result);

        return response()->json(['data' => $result]);
    }
}
