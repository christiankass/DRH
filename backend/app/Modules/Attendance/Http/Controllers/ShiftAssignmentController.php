<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Models\ShiftAssignment;
use App\Modules\Attendance\Models\WorkShift;
use App\Modules\Attendance\Services\AttendanceEngine;
use App\Modules\Core\Http\CrudController;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Planning nominatif : gardes, permanences, mobilisations. Un agent ne peut pas être planifié sur deux créneaux qui se chevauchent. */
class ShiftAssignmentController extends CrudController
{
    protected function model(): string
    {
        return ShiftAssignment::class;
    }

    protected function table(): string
    {
        return 'shift_assignments';
    }

    protected function viewPermission(): string
    {
        return 'attendance.view';
    }

    protected function managePermission(): string
    {
        return 'attendance.manage';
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
        $request->validate(['employee_id' => ['nullable', 'uuid'], 'team_id' => ['nullable', 'uuid'], 'site_id' => ['nullable', 'uuid'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'status' => ['nullable', Rule::in(ShiftAssignment::STATUSES)]]);

        return ShiftAssignment::query()->with(['employee.person', 'shift', 'site', 'team'])
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('team_id'), fn ($q, $id) => $q->where('team_id', $id))
            ->when($request->query('site_id'), fn ($q, $id) => $q->where('site_id', $id))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('from'), fn ($q, $d) => $q->where('work_date', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->where('work_date', '<=', $d))
            ->orderByDesc('work_date')->orderBy('starts_at');
    }

    protected function editable(Model $model): bool
    {
        return $model->status !== 'completed';
    }

    protected function rules(?Model $model): array
    {
        $p = $model ? 'sometimes' : 'required';

        return [
            'employee_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('employees', true)],
            'work_shift_id' => [$p, 'uuid', $this->existsInOrg('work_shifts')],
            'work_date' => [$p, 'date'],
            'site_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('sites', true)],
            'team_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('teams')],
            'assignment_type' => ['sometimes', Rule::in(ShiftAssignment::TYPES)],
            'status' => ['sometimes', Rule::in(ShiftAssignment::STATUSES)],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        /** @var ShiftAssignment|null $model */
        $shift = WorkShift::query()->findOrFail($data['work_shift_id'] ?? $model->work_shift_id);
        $date = CarbonImmutable::parse($data['work_date'] ?? $model->work_date->toDateString());
        $engine = app(AttendanceEngine::class);
        [$start, $end] = $engine->shiftBounds(CarbonImmutable::parse($date->toDateString(), $engine->timezone()), $shift->start_time, $shift->end_time, $shift->crosses_midnight, $shift->duration_minutes);
        $data['starts_at'] = $start->toIso8601String();
        $data['ends_at'] = $end->toIso8601String();

        return $model ? $data : $data + ['created_by' => $this->tenant()->userId()];
    }

    protected function present(Model $a): array
    {
        /** @var ShiftAssignment $a */
        $a->loadMissing(['employee.person', 'shift', 'site', 'team']);

        return [
            'id' => $a->id, 'employee' => $a->employee?->summary(), 'employee_id' => $a->employee_id, 'work_shift' => self::ref($a->shift),
            'work_shift_id' => $a->work_shift_id, 'site' => self::ref($a->site), 'site_id' => $a->site_id, 'team' => self::ref($a->team), 'team_id' => $a->team_id,
            'work_date' => $a->work_date?->toDateString(), 'starts_at' => AttendanceEngine::local($a->starts_at), 'ends_at' => AttendanceEngine::local($a->ends_at),
            'assignment_type' => $a->assignment_type, 'status' => $a->status, 'label' => $a->employee?->person?->fullName(),
        ];
    }
}
