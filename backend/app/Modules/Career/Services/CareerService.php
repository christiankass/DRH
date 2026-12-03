<?php

namespace App\Modules\Career\Services;

use App\Modules\Career\Models\CareerEvent;
use App\Modules\Career\Models\EmployeeAssignment;
use App\Modules\Career\Models\EmployeeGrade;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Personnel\Models\Employee;
use App\Modules\Personnel\Services\EmployeeService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Application des actes de carrière validés (RG005) : l'affectation ou le grade en cours est
 * clos la veille de la date d'effet et une nouvelle ligne est ouverte. L'historique n'est jamais
 * écrasé ; la situation avant et après est photographiée dans l'acte (from_values / to_values).
 */
class CareerService
{
    public const ASSIGNMENT_EVENTS = ['nomination', 'function_change', 'assignment', 'transfer', 'secondment'];

    public const GRADE_EVENTS = ['promotion', 'step_advancement', 'grade_change'];

    public function __construct(private readonly TenantContext $tenant, private readonly EmployeeService $employees) {}

    /** Situation de l'agent à une date (unité, poste, site, grade, échelon). */
    public function snapshot(string $employeeId, string $date): array
    {
        $a = $this->assignmentAt($employeeId, $date);
        $g = $this->gradeAt($employeeId, $date);

        return array_filter([
            'department_id' => $a?->department_id, 'position_id' => $a?->position_id, 'site_id' => $a?->site_id,
            'supervisor_employee_id' => $a?->supervisor_employee_id, 'job_grade_id' => $g?->job_grade_id, 'step' => $g?->step,
            'lifecycle_status' => Employee::query()->whereKey($employeeId)->value('lifecycle_status'),
        ], fn ($v) => $v !== null);
    }

    public function assignmentAt(string $employeeId, string $date): ?EmployeeAssignment
    {
        return EmployeeAssignment::query()->where('employee_id', $employeeId)->where('is_primary', true)
            ->where('status', '<>', 'cancelled')->where('start_date', '<=', $date)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $date))->first();
    }

    public function gradeAt(string $employeeId, string $date): ?EmployeeGrade
    {
        return EmployeeGrade::query()->where('employee_id', $employeeId)->where('start_date', '<=', $date)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $date))->first();
    }

    /** Validation et application d'un acte (une seule transaction). */
    public function approveAndApply(CareerEvent $event): CareerEvent
    {
        if (! in_array($event->status, ['draft', 'pending_approval'], true)) {
            throw ApiException::make('invalid_transition', 409);
        }

        return DB::transaction(function () use ($event) {
            $date = CarbonImmutable::parse($event->effective_date);
            $event->fill([
                'status' => 'approved', 'approved_by' => $this->tenant->userId(), 'approved_at' => now(),
                'from_values' => $this->snapshot($event->employee_id, $date->subDay()->toDateString()),
            ])->save();
            $this->apply($event, $date);
            $event->fill(['status' => 'applied', 'to_values' => $this->snapshot($event->employee_id, $date->toDateString()) + ($event->to_values ?? [])])->save();

            return $event;
        });
    }

    private function apply(CareerEvent $event, CarbonImmutable $date): void
    {
        $employee = Employee::query()->findOrFail($event->employee_id);
        $type = $event->event_type;
        $status = $date->isFuture() ? 'planned' : 'active';

        if (in_array($type, self::ASSIGNMENT_EVENTS, true)) {
            if (! $event->to_department_id) {
                throw ApiException::make('career_target_required', 422);
            }
            $current = $this->assignmentAt($employee->id, $date->toDateString());
            if ($current && $current->start_date->gte($date)) {
                throw ApiException::make('date_before_current_assignment', 422);
            }
            // Affectations futures déjà prévues : remplacées par celle-ci.
            EmployeeAssignment::query()->where('employee_id', $employee->id)->where('is_primary', true)
                ->where('start_date', '>=', $date->toDateString())->where('status', 'planned')->update(['status' => 'cancelled']);
            $current?->update(['end_date' => $date->subDay()->toDateString(), 'status' => $date->isFuture() ? $current->status : 'ended']);
            EmployeeAssignment::create([
                'employee_id' => $employee->id,
                'department_id' => $event->to_department_id,
                'position_id' => $event->to_position_id ?? ($type === 'function_change' ? null : $current?->position_id),
                'site_id' => $event->to_site_id ?? $current?->site_id,
                'supervisor_employee_id' => $event->to_values['supervisor_employee_id'] ?? $current?->supervisor_employee_id,
                'function_title' => $event->to_values['function_title'] ?? null,
                'is_primary' => true, 'is_interim' => (bool) ($event->to_values['is_interim'] ?? false),
                'start_date' => $date->toDateString(), 'career_event_id' => $event->id, 'status' => $status,
                'created_by' => $this->tenant->userId(),
            ]);
        }

        if (in_array($type, self::GRADE_EVENTS, true)) {
            $current = $this->gradeAt($employee->id, $date->toDateString());
            $gradeId = $event->to_job_grade_id ?? $current?->job_grade_id;
            if (! $gradeId) {
                throw ApiException::make('career_target_required', 422);
            }
            if ($current && $current->start_date->gte($date)) {
                throw ApiException::make('date_before_current_assignment', 422);
            }
            $step = $event->to_values['step'] ?? ($type === 'step_advancement' ? (($current?->step ?? 0) + 1) : null);
            $current?->update(['end_date' => $date->subDay()->toDateString()]);
            EmployeeGrade::create([
                'employee_id' => $employee->id, 'job_grade_id' => $gradeId, 'step' => $step,
                'start_date' => $date->toDateString(), 'career_event_id' => $event->id,
            ]);
        }

        if ($type === 'suspension') {
            $this->employees->changeStatus($employee, 'suspended', $date->toDateString(), null, $event->comment, $event->decision_reference);
        }
        if ($type === 'reinstatement') {
            $this->employees->changeStatus($employee, 'active', $date->toDateString(), null, $event->comment, $event->decision_reference);
        }
    }
}
