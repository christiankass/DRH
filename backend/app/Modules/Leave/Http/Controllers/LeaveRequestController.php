<?php

namespace App\Modules\Leave\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Leave\Services\LeaveService;
use App\Modules\Workflow\Services\WorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Demandes de congé et de permission (M08) : saisie (par le gestionnaire RH ou l'agent depuis
 * son portail), soumission avec contrôles, circuit de validation, annulation, rappel anticipé.
 */
class LeaveRequestController extends CrudController
{
    protected function model(): string
    {
        return LeaveRequest::class;
    }

    protected function table(): string
    {
        return 'leave_requests';
    }

    protected function viewPermission(): string
    {
        return 'leave.view';
    }

    protected function managePermission(): string
    {
        return 'leave.manage';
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
        $request->validate(['employee_id' => ['nullable', 'uuid'], 'leave_type_id' => ['nullable', 'uuid'], 'status' => ['nullable', Rule::in(LeaveRequest::STATUSES)],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'department_id' => ['nullable', 'uuid']]);

        return LeaveRequest::query()->with(['employee.person', 'type', 'interim.person'])
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('leave_type_id'), fn ($q, $id) => $q->where('leave_type_id', $id))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('from'), fn ($q, $d) => $q->where('end_date', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->where('start_date', '<=', $d))
            ->when($request->query('department_id'), fn ($q, $id) => $q->whereIn('employee_id', DB::table('employee_assignments')
                ->where('department_id', $id)->where('is_primary', true)->whereNull('end_date')->select('employee_id')))
            ->orderByDesc('start_date');
    }

    protected function editable(Model $model): bool
    {
        return $model->status === 'draft';
    }

    protected function rules(?Model $model): array
    {
        return self::requestRules($model, $this->tenant()->organizationId())
            + ['employee_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('employees', true)]];
    }

    public static function requestRules(?Model $model, string $org): array
    {
        $p = $model ? 'sometimes' : 'required';

        return [
            'leave_type_id' => [$p, 'uuid', Rule::exists('leave_types', 'id')->where('organization_id', $org)],
            'start_date' => [$p, 'date'],
            'end_date' => [$p, 'date', 'after_or_equal:start_date'],
            'start_half_day' => ['sometimes', 'boolean'],
            'end_half_day' => ['sometimes', 'boolean'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'interim_employee_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('employees', 'id')->where('organization_id', $org)->whereNull('deleted_at')],
            'supporting_document_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('documents', 'id')->where('organization_id', $org)],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        return self::prepareRequest($data, $model, $this->tenant()->userId());
    }

    /** Décompte des jours selon le type (jours ouvrables ou calendaires, fériés exclus). */
    public static function prepareRequest(array $data, ?Model $model, ?string $userId): array
    {
        /** @var LeaveRequest|null $model */
        $type = LeaveType::query()->findOrFail($data['leave_type_id'] ?? $model->leave_type_id);
        $start = $data['start_date'] ?? $model->start_date->toDateString();
        $end = $data['end_date'] ?? $model->end_date->toDateString();
        if ($end < $start) {
            throw ApiException::make('validation_failed', 422, ['end_date' => [__('validation.after_or_equal', ['attribute' => __('validation.attributes.end_date'), 'date' => $start])]]);
        }
        if (($data['interim_employee_id'] ?? null) && $data['interim_employee_id'] === ($data['employee_id'] ?? $model?->employee_id)) {
            throw ApiException::make('validation_failed', 422, ['interim_employee_id' => [__('api.errors.interim_self')]]);
        }
        $days = app(LeaveService::class)->countDays($type, $start, $end,
            (bool) ($data['start_half_day'] ?? $model?->start_half_day), (bool) ($data['end_half_day'] ?? $model?->end_half_day));
        if ($days <= 0) {
            throw ApiException::make('validation_failed', 422, ['end_date' => [__('api.errors.leave_no_working_day')]]);
        }
        $data['days_requested'] = $days;

        return $model ? $data : $data + ['status' => 'draft', 'created_by' => $userId];
    }

    public function submit(string $id, LeaveService $service): JsonResponse
    {
        $request = $this->find($id);
        $this->authorizeOwnerOr($request, 'leave.manage');

        return response()->json(['data' => $this->present($service->submit($request)->fresh())]);
    }

    public function approve(Request $http, string $id, LeaveService $service): JsonResponse
    {
        return $this->decide($http, $id, 'approve', $service);
    }

    public function reject(Request $http, string $id, LeaveService $service): JsonResponse
    {
        return $this->decide($http, $id, 'reject', $service);
    }

    /** Renvoi au demandeur pour complément : la demande repasse en brouillon. */
    public function sendBack(Request $http, string $id, LeaveService $service): JsonResponse
    {
        return $this->decide($http, $id, 'return', $service);
    }

    private function decide(Request $http, string $id, string $action, LeaveService $service): JsonResponse
    {
        $data = $http->validate(['comment' => [$action === 'approve' ? 'nullable' : 'required', 'string', 'max:2000']]);
        $request = $service->decide($this->findForDecision($id), $action, $data['comment'] ?? null);
        $this->audit()->log($action, 'leave_requests', $request->id, newValues: ['status' => $request->status]);

        return response()->json(['data' => $this->present($request)]);
    }

    public function cancel(Request $http, string $id, LeaveService $service): JsonResponse
    {
        $request = $this->find($id);
        $this->authorizeOwnerOr($request, 'leave.manage');
        $data = $http->validate(['comment' => ['nullable', 'string', 'max:2000']]);
        $service->cancel($request, $data['comment'] ?? null);
        $this->audit()->log('cancel', 'leave_requests', $request->id);

        return response()->json(['data' => $this->present($request->fresh())]);
    }

    public function interrupt(Request $http, string $id, LeaveService $service): JsonResponse
    {
        $this->authorize('leave.manage');
        $data = $http->validate(['actual_return_date' => ['required', 'date'], 'comment' => ['nullable', 'string', 'max:2000']]);
        $request = $service->interrupt($this->find($id), $data['actual_return_date'], $data['comment'] ?? null);
        $this->audit()->log('interrupt', 'leave_requests', $request->id, newValues: $data);

        return response()->json(['data' => $this->present($request->fresh())]);
    }

    /** Fiche : gestionnaires, valideurs du circuit en cours, ou l'agent lui-même. */
    public function show(string $id): JsonResponse
    {
        $request = $this->findForDecision($id);

        return response()->json(['data' => $this->present($request)]);
    }

    private function findForDecision(string $id): LeaveRequest
    {
        /** @var LeaveRequest $request */
        $request = $this->find($id);
        $workflow = app(WorkflowService::class);
        $instance = $workflow->current(LeaveService::SUBJECT, $request->id);
        $allowed = Gate::allows('leave.view') || $request->employee_id === $workflow->ownEmployeeId()
            || ($instance?->status === 'in_progress' && $workflow->canAct($instance, $request->employee_id, 'leave.approve'))
            || (! $instance && Gate::allows('leave.approve'));
        if (! $allowed) {
            throw ApiException::make('forbidden', 403);
        }

        return $request;
    }

    private function authorizeOwnerOr(LeaveRequest $request, string $permission): void
    {
        if ($request->employee_id !== app(WorkflowService::class)->ownEmployeeId()) {
            $this->authorize($permission);
        }
    }

    protected function present(Model $r): array
    {
        /** @var LeaveRequest $r */
        $r->loadMissing(['employee.person', 'type', 'interim.person']);
        $workflow = app(WorkflowService::class);
        $instance = $workflow->current(LeaveService::SUBJECT, $r->id);
        $pending = in_array($r->status, ['submitted', 'in_review'], true);

        return [
            'id' => $r->id, 'reference_number' => $r->reference_number, 'employee' => $r->employee?->summary(), 'employee_id' => $r->employee_id,
            'leave_type' => self::ref($r->type), 'leave_type_id' => $r->leave_type_id, 'start_date' => $r->start_date?->toDateString(),
            'end_date' => $r->end_date?->toDateString(), 'start_half_day' => $r->start_half_day, 'end_half_day' => $r->end_half_day,
            'days_requested' => $r->days_requested, 'reason' => $r->reason, 'interim' => $r->interim?->summary(), 'interim_employee_id' => $r->interim_employee_id,
            'supporting_document_id' => $r->supporting_document_id, 'status' => $r->status, 'submitted_at' => $r->submitted_at?->toIso8601String(),
            'decided_at' => $r->decided_at?->toIso8601String(), 'actual_return_date' => $r->actual_return_date?->toDateString(),
            'workflow' => $workflow->history(LeaveService::SUBJECT, $r->id),
            'can_decide' => $pending && $r->employee_id !== $workflow->ownEmployeeId() && $r->created_by !== $this->tenant()->userId()
                && $workflow->canAct($instance?->status === 'in_progress' ? $instance : null, $r->employee_id, 'leave.approve'),
            'label' => $r->reference_number ?? $r->type?->translate('name'),
        ];
    }
}
