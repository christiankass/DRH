<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Models\WorkShift;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Postes (vacations) d'un régime horaire : heures de début et de fin, pause, garde. */
class WorkShiftController extends CrudController
{
    protected function model(): string
    {
        return WorkShift::class;
    }

    protected function table(): string
    {
        return 'work_shifts';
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

    protected function query(Request $request): Builder
    {
        $request->validate(['work_schedule_id' => ['nullable', 'uuid']]);

        return WorkShift::query()->with('schedule')
            ->when($request->query('work_schedule_id'), fn ($q, $id) => $q->where('work_schedule_id', $id))
            ->orderBy('work_schedule_id')->orderBy('start_time');
    }

    protected function rules(?Model $model): array
    {
        $p = $model ? 'sometimes' : 'required';

        return [
            'work_schedule_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('work_schedules')],
            'code' => [$p, 'string', 'max:30', 'regex:/^[A-Za-z0-9_.\-]+$/'],
            'start_time' => [$p, 'date_format:H:i'],
            'end_time' => [$p, 'date_format:H:i'],
            'duration_minutes' => ['sometimes', 'nullable', 'integer', 'between:1,1440'],
            'break_minutes' => ['sometimes', 'integer', 'between:0,600'],
            'is_guard' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        /** @var WorkShift|null $model */
        $scheduleId = $model?->work_schedule_id ?? $data['work_schedule_id'];
        if (isset($data['code'])) {
            $data['code'] = strtoupper($data['code']);
            $taken = WorkShift::query()->where('work_schedule_id', $scheduleId)->where('code', $data['code'])
                ->when($model, fn ($q) => $q->where('id', '<>', $model->id))->exists();
            if ($taken) {
                throw ApiException::make('validation_failed', 422, ['code' => [__('api.errors.duplicate_code')]]);
            }
        }
        $start = $data['start_time'] ?? substr((string) $model?->start_time, 0, 5);
        $end = $data['end_time'] ?? substr((string) $model?->end_time, 0, 5);
        $span = (strtotime("1970-01-01 {$end}") - strtotime("1970-01-01 {$start}")) / 60;
        $data['crosses_midnight'] = $span <= 0;
        if (empty($data['duration_minutes'])) {
            $data['duration_minutes'] = $model?->duration_minutes && ! isset($data['start_time']) && ! isset($data['end_time'])
                ? $model->duration_minutes : (int) ($span <= 0 ? $span + 1440 : $span);
        }

        return $data;
    }

    protected function inUse(Model $model): bool
    {
        return DB::table('shift_assignments')->where('work_shift_id', $model->getKey())->exists();
    }

    protected function present(Model $s): array
    {
        /** @var WorkShift $s */
        return [
            'id' => $s->id, 'work_schedule_id' => $s->work_schedule_id, 'work_schedule' => self::ref($s->schedule), 'code' => $s->code,
            'name' => $s->name, 'name_display' => $s->translate('name'), 'start_time' => substr($s->start_time, 0, 5), 'end_time' => substr($s->end_time, 0, 5),
            'crosses_midnight' => $s->crosses_midnight, 'duration_minutes' => $s->duration_minutes, 'break_minutes' => $s->break_minutes, 'is_guard' => $s->is_guard,
        ];
    }
}
