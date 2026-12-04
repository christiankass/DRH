<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Models\EmployeeSchedule;
use App\Modules\Core\Http\CrudController;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Régime horaire de référence de chaque agent sur une période (sans chevauchement). */
class EmployeeScheduleController extends CrudController
{
    protected function model(): string
    {
        return EmployeeSchedule::class;
    }

    protected function table(): string
    {
        return 'employee_schedules';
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
        $request->validate(['employee_id' => ['nullable', 'uuid'], 'work_schedule_id' => ['nullable', 'uuid']]);

        return EmployeeSchedule::query()->with(['employee.person', 'schedule'])
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('work_schedule_id'), fn ($q, $id) => $q->where('work_schedule_id', $id))
            ->orderByDesc('start_date');
    }

    protected function rules(?Model $model): array
    {
        $p = $model ? 'sometimes' : 'required';

        return [
            'employee_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('employees', true)],
            'work_schedule_id' => [$p, 'uuid', $this->existsInOrg('work_schedules')],
            'start_date' => [$p, 'date'],
            'end_date' => ['sometimes', 'nullable', 'date', 'after_or_equal:start_date'],
        ];
    }

    protected function present(Model $s): array
    {
        /** @var EmployeeSchedule $s */
        $s->loadMissing(['employee.person', 'schedule']);

        return [
            'id' => $s->id, 'employee' => $s->employee?->summary(), 'employee_id' => $s->employee_id, 'work_schedule' => self::ref($s->schedule),
            'work_schedule_id' => $s->work_schedule_id, 'start_date' => $s->start_date?->toDateString(), 'end_date' => $s->end_date?->toDateString(),
            'label' => $s->employee?->person?->fullName(),
        ];
    }
}
