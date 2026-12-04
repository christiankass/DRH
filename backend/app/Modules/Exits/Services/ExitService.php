<?php

namespace App\Modules\Exits\Services;

use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Exits\Models\EmployeeExit;
use App\Modules\Personnel\Models\Employee;
use App\Modules\Personnel\Services\EmployeeService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Prise d'effet d'un départ validé : l'agent passe au statut « sorti » à la date d'effet, son
 * affectation, son grade et son contrat en cours sont clôturés à cette date. Un départ validé
 * à date future prend effet à la date prévue (commande sigrh:apply-exits, quotidienne).
 */
class ExitService
{
    public function __construct(private readonly TenantContext $tenant, private readonly EmployeeService $employees) {}

    public function isEffective(EmployeeExit $exit): bool
    {
        return $exit->employee?->lifecycle_status === 'exited';
    }

    /** Applique le départ si sa date d'effet est atteinte ; renvoie true s'il a pris effet. */
    public function applyIfDue(EmployeeExit $exit): bool
    {
        $date = CarbonImmutable::parse($exit->effective_date);
        /** @var Employee $employee */
        $employee = $exit->employee;
        if ($date->isFuture() || $employee->lifecycle_status === 'exited' || ! in_array($exit->status, ['validated', 'settled'], true)) {
            return false;
        }

        DB::transaction(function () use ($exit, $employee, $date) {
            $d = $date->toDateString();
            $this->employees->changeStatus($employee, 'exited', $d, null, $exit->reason ?: $exit->exit_type, $exit->decision_reference);
            DB::table('employee_assignments')->where('employee_id', $employee->id)->whereIn('status', ['active', 'planned'])
                ->where('start_date', '<=', $d)->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>', $d))
                ->update(['end_date' => $d, 'status' => 'ended', 'updated_at' => now()]);
            DB::table('employee_assignments')->where('employee_id', $employee->id)->where('status', 'planned')
                ->where('start_date', '>', $d)->update(['status' => 'cancelled', 'updated_at' => now()]);
            DB::table('employee_grades')->where('employee_id', $employee->id)->where('start_date', '<=', $d)
                ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>', $d))->update(['end_date' => $d]);
            DB::table('employment_contracts')->where('employee_id', $employee->id)->whereIn('status', ['active', 'suspended'])
                ->where('start_date', '<=', $d)->update([
                    'status' => $exit->exit_type === 'dismissal' ? 'terminated' : 'ended',
                    'end_date' => DB::raw("least(coalesce(end_date, '{$d}'::date), '{$d}'::date)"),
                    'termination_reason' => $exit->exit_type === 'dismissal' ? ($exit->reason ?: $exit->decision_reference) : DB::raw('termination_reason'),
                    'updated_at' => now(),
                ]);
        });

        return true;
    }

    /** Années de service entre la date d'ancienneté (ou d'embauche) et la date de départ (calcul factuel). */
    public function serviceYears(Employee $employee, string $exitDate): ?float
    {
        $start = $employee->seniority_date ?? $employee->hire_date;
        if (! $start) {
            return null;
        }
        $from = CarbonImmutable::parse($start);
        $to = CarbonImmutable::parse($exitDate);

        return $to->lt($from) ? 0.0 : round($from->floatDiffInYears($to), 2);
    }

    /** Départs validés dont la date est atteinte, institution par institution (commande planifiée). */
    public function applyDueEverywhere(): int
    {
        $count = 0;
        foreach ($this->tenant->asPlatformAdmin(fn () => DB::table('organizations')->pluck('id')) as $org) {
            $count += $this->tenant->runAs(null, $org, fn () => EmployeeExit::query()->with('employee')
                ->whereIn('status', ['validated', 'settled'])->where('effective_date', '<=', now()->toDateString())
                ->whereHas('employee', fn ($q) => $q->where('lifecycle_status', '<>', 'exited'))->get()
                ->filter(fn (EmployeeExit $x) => $this->applyIfDue($x))->count());
        }

        return $count;
    }
}
