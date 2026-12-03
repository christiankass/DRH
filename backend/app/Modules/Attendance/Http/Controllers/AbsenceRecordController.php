<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Models\AbsenceRecord;
use App\Modules\Attendance\Services\AttendanceEngine;
use App\Modules\Core\Http\CrudController;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Absences constatées ou autorisées (maladie, sortie autorisée, absence injustifiée...). */
class AbsenceRecordController extends CrudController
{
    protected function model(): string
    {
        return AbsenceRecord::class;
    }

    protected function table(): string
    {
        return 'absence_records';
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
        $request->validate(['employee_id' => ['nullable', 'uuid'], 'absence_reason_id' => ['nullable', 'uuid'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        return AbsenceRecord::query()->with(['employee.person', 'reason'])
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('absence_reason_id'), fn ($q, $id) => $q->where('absence_reason_id', $id))
            ->when($request->query('from'), fn ($q, $d) => $q->where('end_at', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->where('start_at', '<=', CarbonImmutable::parse($d)->endOfDay()))
            ->orderByDesc('start_at');
    }

    protected function rules(?Model $model): array
    {
        $p = $model ? 'sometimes' : 'required';
        $org = $this->tenant()->organizationId();

        return [
            'employee_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('employees', true)],
            'absence_reason_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('reference_values', 'id')->where('domain', 'absence_reason')
                ->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $org))],
            'start_at' => [$p, 'date'],
            'end_at' => [$p, 'date', 'after:start_at'],
            'is_justified' => ['sometimes', 'boolean'],
            'is_paid' => ['sometimes', 'nullable', 'boolean'],
            'supporting_document_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('documents', true)],
            'comment' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        $engine = app(AttendanceEngine::class);
        foreach (['start_at', 'end_at'] as $field) {
            if (! empty($data[$field])) {
                $data[$field] = $engine->toUtc($data[$field]);
            }
        }

        return $model ? $data : $data + ['recorded_by' => $this->tenant()->userId()];
    }

    /** Les journées couvertes sont recalculées (absence justifiée => journée excusée). */
    protected function saved(Model $model, array $data, bool $created): void
    {
        /** @var AbsenceRecord $model */
        $engine = app(AttendanceEngine::class);
        $to = min(CarbonImmutable::parse($model->end_at), CarbonImmutable::now());
        foreach (CarbonPeriod::create(CarbonImmutable::parse($model->start_at)->toDateString(), $to->toDateString()) as $day) {
            $engine->computeDay($model->employee_id, CarbonImmutable::parse($day->toDateString(), $engine->timezone()));
        }
    }

    protected function present(Model $a): array
    {
        /** @var AbsenceRecord $a */
        $a->loadMissing(['employee.person', 'reason']);

        return [
            'id' => $a->id, 'employee' => $a->employee?->summary(), 'employee_id' => $a->employee_id,
            'absence_reason' => $a->reason ? ['id' => $a->reason->id, 'code' => $a->reason->code, 'name_display' => $a->reason->translate('label')] : null,
            'absence_reason_id' => $a->absence_reason_id, 'start_at' => AttendanceEngine::local($a->start_at), 'end_at' => AttendanceEngine::local($a->end_at),
            'is_justified' => $a->is_justified, 'is_paid' => $a->is_paid, 'supporting_document_id' => $a->supporting_document_id,
            'leave_request_id' => $a->leave_request_id, 'comment' => $a->comment, 'label' => $a->employee?->person?->fullName(),
        ];
    }
}
