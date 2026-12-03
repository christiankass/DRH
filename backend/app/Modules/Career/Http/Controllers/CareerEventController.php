<?php

namespace App\Modules\Career\Http\Controllers;

use App\Modules\Career\Models\CareerEvent;
use App\Modules\Career\Services\CareerService;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Actes de carrière (M06) : nominations, promotions, avancements, mutations, détachements...
 * Saisis en brouillon, soumis, puis validés par une autorité (careers.approve) qui les applique.
 */
class CareerEventController extends CrudController
{
    protected function model(): string
    {
        return CareerEvent::class;
    }

    protected function table(): string
    {
        return 'career_events';
    }

    protected function viewPermission(): string
    {
        return 'careers.view';
    }

    protected function managePermission(): string
    {
        return 'careers.manage';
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
            'employee_id' => ['nullable', 'uuid'], 'status' => ['nullable', Rule::in(CareerEvent::STATUSES)],
            'event_type' => ['nullable', Rule::in(CareerEvent::TYPES)],
        ]);

        return CareerEvent::query()->with(['employee.person', 'department', 'position', 'grade', 'site'])
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('event_type'), fn ($q, $t) => $q->where('event_type', $t))
            ->orderByDesc('effective_date')->orderByDesc('created_at');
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
            'event_type' => [$p, Rule::in(array_diff(CareerEvent::TYPES, ['hiring', 'exit']))],
            'effective_date' => [$p, 'date'],
            'decision_reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'decision_date' => ['sometimes', 'nullable', 'date'],
            'decision_authority' => ['sometimes', 'nullable', 'string', 'max:150'],
            'to_department_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('departments', true)],
            'to_position_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('positions', true)],
            'to_job_grade_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('job_grades')],
            'to_site_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('sites', true)],
            'to_step' => ['sometimes', 'nullable', 'integer', 'between:1,99'],
            'to_supervisor_employee_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('employees', true)],
            'comment' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        $to = $model?->to_values ?? [];
        foreach (['to_step' => 'step', 'to_supervisor_employee_id' => 'supervisor_employee_id'] as $field => $key) {
            if (array_key_exists($field, $data)) {
                $to[$key] = $data[$field];
                unset($data[$field]);
            }
        }
        $data['to_values'] = array_filter($to, fn ($v) => $v !== null);

        return $model ? $data : $data + ['status' => 'draft', 'created_by' => $this->tenant()->userId()];
    }

    public function submit(string $id): JsonResponse
    {
        $this->authorize('careers.manage');
        $event = $this->find($id);
        if ($event->status !== 'draft') {
            throw ApiException::make('invalid_transition', 409);
        }
        $event->update(['status' => 'pending_approval']);

        return response()->json(['data' => $this->present($event->fresh())]);
    }

    public function approve(string $id, CareerService $service): JsonResponse
    {
        $this->authorize('careers.approve');
        $event = $service->approveAndApply($this->find($id));
        $this->audit()->log('approve', 'career_events', $event->id, newValues: ['event_type' => $event->event_type]);

        return response()->json(['data' => $this->present($event->fresh())]);
    }

    public function reject(Request $request, string $id): JsonResponse
    {
        $this->authorize('careers.approve');
        $event = $this->find($id);
        if (! in_array($event->status, ['draft', 'pending_approval'], true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        $data = $request->validate(['comment' => ['nullable', 'string', 'max:5000']]);
        $event->update(['status' => 'rejected', 'comment' => trim(($event->comment ? $event->comment."\n" : '').($data['comment'] ?? '')) ?: null]);
        $this->audit()->log('reject', 'career_events', $event->id);

        return response()->json(['data' => $this->present($event->fresh())]);
    }

    public function cancel(string $id): JsonResponse
    {
        $this->authorize('careers.manage');
        $event = $this->find($id);
        if (! $this->editable($event)) {
            throw ApiException::make('invalid_transition', 409);
        }
        $event->update(['status' => 'cancelled']);

        return response()->json(['data' => $this->present($event->fresh())]);
    }

    protected function present(Model $e): array
    {
        /** @var CareerEvent $e */
        $e->loadMissing(['employee.person', 'department', 'position', 'grade', 'site']);

        return [
            'id' => $e->id,
            'employee' => $e->employee?->summary(),
            'employee_id' => $e->employee_id,
            'event_type' => $e->event_type,
            'effective_date' => $e->effective_date?->toDateString(),
            'decision_reference' => $e->decision_reference,
            'decision_date' => $e->decision_date?->toDateString(),
            'decision_authority' => $e->decision_authority,
            'to_department' => self::ref($e->department),
            'to_department_id' => $e->to_department_id,
            'to_position' => self::ref($e->position, 'title'),
            'to_position_id' => $e->to_position_id,
            'to_job_grade' => self::ref($e->grade),
            'to_job_grade_id' => $e->to_job_grade_id,
            'to_site' => self::ref($e->site),
            'to_site_id' => $e->to_site_id,
            'to_step' => $e->to_values['step'] ?? null,
            'to_supervisor_employee_id' => $e->to_values['supervisor_employee_id'] ?? null,
            'from_values' => $e->from_values,
            'to_values' => $e->to_values,
            'comment' => $e->comment,
            'status' => $e->status,
            'approved_at' => $e->approved_at?->toIso8601String(),
            'editable' => $this->editable($e),
            'label' => $e->event_type,
        ];
    }
}
