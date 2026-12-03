<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Models\WorkSchedule;
use App\Modules\Core\Http\CrudController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Régimes horaires (D-TEMPS-1) : journée, nuit, gardes, permanences, rotations. Le modèle hebdomadaire associe à chaque jour le code d'un poste du régime. */
class WorkScheduleController extends CrudController
{
    protected function model(): string
    {
        return WorkSchedule::class;
    }

    protected function table(): string
    {
        return 'work_schedules';
    }

    protected function viewPermission(): string
    {
        return 'attendance.view';
    }

    protected function managePermission(): string
    {
        return 'attendance.manage';
    }

    protected function rules(?Model $model): array
    {
        $rules = [
            'schedule_type' => [$model ? 'sometimes' : 'required', Rule::in(WorkSchedule::TYPES)],
            'rotation_cycle_days' => ['sometimes', 'nullable', 'integer', 'between:1,366'],
            'late_tolerance_minutes' => ['sometimes', 'nullable', 'integer', 'between:0,600'],
            'valid_from' => ['sometimes', 'nullable', 'date'],
            'valid_to' => ['sometimes', 'nullable', 'date', 'after_or_equal:valid_from'],
            'is_active' => ['sometimes', 'boolean'],
        ];
        foreach (WorkSchedule::DAYS as $day) {
            $rules["pattern_{$day}"] = ['sometimes', 'nullable', 'string', 'max:30'];
        }

        return $rules;
    }

    protected function prepare(array $data, ?Model $model): array
    {
        $pattern = $model?->weekly_pattern ?? [];
        foreach (WorkSchedule::DAYS as $day) {
            if (array_key_exists("pattern_{$day}", $data)) {
                $pattern[$day] = $data["pattern_{$day}"] ? strtoupper(trim($data["pattern_{$day}"])) : null;
                unset($data["pattern_{$day}"]);
            }
        }
        $data['weekly_pattern'] = $pattern;
        if (array_key_exists('valid_from', $data) && $data['valid_from'] === null) {
            unset($data['valid_from']); // date du jour par défaut
        }

        return $data;
    }

    protected function inUse(Model $model): bool
    {
        return DB::table('employee_schedules')->where('work_schedule_id', $model->getKey())->exists()
            || DB::table('shift_assignments')->whereIn('work_shift_id', DB::table('work_shifts')->where('work_schedule_id', $model->getKey())->select('id'))->exists();
    }

    protected function present(Model $s): array
    {
        /** @var WorkSchedule $s */
        $pattern = $s->weekly_pattern ?? [];
        $out = [
            'id' => $s->id, 'code' => $s->code, 'name' => $s->name, 'name_display' => $s->translate('name'), 'schedule_type' => $s->schedule_type,
            'weekly_pattern' => $pattern, 'rotation_cycle_days' => $s->rotation_cycle_days, 'late_tolerance_minutes' => $s->late_tolerance_minutes,
            'valid_from' => $s->valid_from?->toDateString(), 'valid_to' => $s->valid_to?->toDateString(), 'is_active' => $s->is_active,
            'shifts' => $s->shifts()->orderBy('start_time')->get()->map(fn ($sh) => ['id' => $sh->id, 'code' => $sh->code, 'name_display' => $sh->translate('name'),
                'start_time' => substr($sh->start_time, 0, 5), 'end_time' => substr($sh->end_time, 0, 5)])->values(),
        ];
        foreach (WorkSchedule::DAYS as $day) {
            $out["pattern_{$day}"] = $pattern[$day] ?? null;
        }

        return $out;
    }
}
