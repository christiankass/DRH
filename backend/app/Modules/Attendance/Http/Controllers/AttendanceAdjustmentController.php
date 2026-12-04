<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Models\AttendanceAdjustment;
use App\Modules\Attendance\Models\AttendanceEvent;
use App\Modules\Attendance\Services\AttendanceEngine;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Corrections de présence (RG007) : ajout d'un pointage oublié, annulation, changement d'heure
 * ou de type, excuse. Toujours justifiées, puis validées par une autre personne que le
 * demandeur ; la validation recalcule la journée concernée.
 */
class AttendanceAdjustmentController extends CrudController
{
    protected function model(): string
    {
        return AttendanceAdjustment::class;
    }

    protected function table(): string
    {
        return 'attendance_adjustments';
    }

    protected function viewPermission(): string
    {
        return 'attendance.view';
    }

    protected function managePermission(): string
    {
        return 'attendance.adjust';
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
        $request->validate(['employee_id' => ['nullable', 'uuid'], 'status' => ['nullable', Rule::in(AttendanceAdjustment::STATUSES)],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        return AttendanceAdjustment::query()->with(['employee.person', 'event'])
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('from'), fn ($q, $d) => $q->where('work_date', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->where('work_date', '<=', $d))
            ->orderByRaw("status = 'requested' DESC")->orderByDesc('requested_at');
    }

    protected function editable(Model $model): bool
    {
        return $model->status === 'requested';
    }

    protected function rules(?Model $model): array
    {
        return self::adjustmentRules($model, $this->tenant()->organizationId())
            + ['employee_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('employees', true)]];
    }

    public static function adjustmentRules(?Model $model, string $organizationId): array
    {
        $p = $model ? 'sometimes' : 'required';

        return [
            'adjustment_type' => [$model ? 'prohibited' : 'required', Rule::in(AttendanceAdjustment::TYPES)],
            'attendance_event_id' => [$model ? 'prohibited' : 'nullable', 'required_unless:adjustment_type,add_event,excuse', 'uuid',
                Rule::exists('attendance_events', 'id')->where('organization_id', $organizationId)],
            'work_date' => [$model ? 'sometimes' : 'required_if:adjustment_type,add_event,excuse', 'nullable', 'date'],
            'corrected_occurred_at' => ['sometimes', 'nullable', 'required_if:adjustment_type,add_event,change_time', 'date'],
            'corrected_event_type' => ['sometimes', 'nullable', 'required_if:adjustment_type,change_type', Rule::in(AttendanceEvent::TYPES)],
            'reason' => [$p, 'string', 'min:3', 'max:2000'],
            'supporting_document_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('documents', 'id')->where('organization_id', $organizationId)],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        if ($model && ! empty($data['corrected_occurred_at'])) {
            $data['corrected_occurred_at'] = app(AttendanceEngine::class)->toUtc($data['corrected_occurred_at']);
        }

        return $model ? $data : self::prepareRequest($data, $this->tenant()->userId());
    }

    /** Complète une demande : journée déduite du pointage corrigé, demandeur. */
    public static function prepareRequest(array $data, string $userId): array
    {
        if (! empty($data['corrected_occurred_at'])) {
            $data['corrected_occurred_at'] = app(AttendanceEngine::class)->toUtc($data['corrected_occurred_at']);
        }
        if (! empty($data['attendance_event_id'])) {
            $event = AttendanceEvent::query()->findOrFail($data['attendance_event_id']);
            if ($event->employee_id !== $data['employee_id']) {
                throw ApiException::make('validation_failed', 422, ['attendance_event_id' => [__('api.errors.event_not_employee')]]);
            }
            $data['work_date'] ??= CarbonImmutable::parse($event->occurred_at)->setTimezone(app(AttendanceEngine::class)->timezone())->toDateString();
        }
        if (($data['adjustment_type'] ?? null) === 'add_event') {
            $data['corrected_event_type'] ??= 'check_in';
        }

        return $data + ['status' => 'requested', 'requested_by' => $userId, 'requested_at' => now()];
    }

    public function approve(string $id): JsonResponse
    {
        return $this->decide($id, 'approved');
    }

    public function reject(string $id): JsonResponse
    {
        return $this->decide($id, 'rejected');
    }

    public function cancel(string $id): JsonResponse
    {
        $adjustment = $this->find($id);
        if ($adjustment->requested_by !== $this->tenant()->userId()) {
            $this->authorize('attendance.adjust');
        }
        if ($adjustment->status !== 'requested') {
            throw ApiException::make('invalid_transition', 409);
        }
        $adjustment->update(['status' => 'cancelled']);

        return response()->json(['data' => $this->present($adjustment->fresh())]);
    }

    private function decide(string $id, string $status): JsonResponse
    {
        $this->authorize('attendance.adjust');
        $adjustment = $this->find($id);
        if ($adjustment->status !== 'requested') {
            throw ApiException::make('invalid_transition', 409);
        }
        if ($adjustment->requested_by === $this->tenant()->userId()) {
            throw ApiException::make('same_requester', 403);
        }
        $adjustment->update(['status' => $status, 'decided_by' => $this->tenant()->userId(), 'decided_at' => now()]);
        if ($status === 'approved') {
            $engine = app(AttendanceEngine::class);
            $engine->computeDay($adjustment->employee_id, CarbonImmutable::parse($adjustment->work_date->toDateString(), $engine->timezone()));
        }
        $this->audit()->log($status === 'approved' ? 'approve' : 'reject', 'attendance_adjustments', $adjustment->id);

        return response()->json(['data' => $this->present($adjustment->fresh())]);
    }

    protected function present(Model $a): array
    {
        /** @var AttendanceAdjustment $a */
        $a->loadMissing(['employee.person', 'event']);

        return [
            'id' => $a->id, 'employee' => $a->employee?->summary(), 'employee_id' => $a->employee_id, 'attendance_event_id' => $a->attendance_event_id,
            'event' => $a->event ? ['event_type' => $a->event->event_type, 'occurred_at' => AttendanceEngine::local($a->event->occurred_at)] : null,
            'work_date' => $a->work_date?->toDateString(), 'adjustment_type' => $a->adjustment_type,
            'corrected_occurred_at' => AttendanceEngine::local($a->corrected_occurred_at), 'corrected_event_type' => $a->corrected_event_type,
            'reason' => $a->reason, 'supporting_document_id' => $a->supporting_document_id, 'status' => $a->status,
            'requested_by' => $a->requested_by, 'requested_at' => $a->requested_at?->toIso8601String(),
            'decided_by' => $a->decided_by, 'decided_at' => $a->decided_at?->toIso8601String(),
            'mine' => $a->requested_by === $this->tenant()->userId(), 'label' => $a->adjustment_type,
        ];
    }
}
