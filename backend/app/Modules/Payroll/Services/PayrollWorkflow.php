<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Organization\Services\Settings;
use App\Modules\Payroll\Models\PayrollApproval;
use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\Payroll\Models\PayrollRunItem;
use App\Modules\Payroll\Models\Payslip;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cycle d'une exécution de paie : soumission par le préparateur, validations successives par
 * d'autres personnes (nombre de niveaux paramétrable, D-PAIE-5), clôture avec contrôle de la
 * synchronisation Edge (RG016), émission des bulletins et verrouillage des présences.
 */
class PayrollWorkflow
{
    public function __construct(private readonly TenantContext $tenant, private readonly Settings $settings) {}

    public function levels(): int
    {
        return max(1, min(5, (int) $this->settings->get('payroll.approval_levels', 1)));
    }

    public function submit(PayrollRun $run): PayrollRun
    {
        if ($run->status !== 'calculated') {
            throw ApiException::make('invalid_transition', 409);
        }
        if ($run->run_type === 'simulation') {
            throw ApiException::make('simulation_not_approvable', 409);
        }
        $run->update(['status' => 'under_review', 'prepared_by' => $this->tenant->userId()]);

        return $run;
    }

    /** Validations du cycle en cours (depuis le dernier renvoi). */
    public function currentApprovals(PayrollRun $run): Collection
    {
        $approvals = PayrollApproval::query()->where('payroll_run_id', $run->id)->orderBy('decided_at')->get();
        $lastReturn = $approvals->filter(fn ($a) => $a->decision !== 'approved')->last();

        return $lastReturn ? $approvals->filter(fn ($a) => $a->decided_at > $lastReturn->decided_at)->values() : $approvals;
    }

    public function decide(PayrollRun $run, string $decision, ?string $comment): PayrollRun
    {
        if ($run->status !== 'under_review') {
            throw ApiException::make('invalid_transition', 409);
        }
        $user = $this->tenant->userId();
        $current = $this->currentApprovals($run);
        // Séparation des tâches (RG008, T10) : ni le préparateur, ni deux fois la même personne.
        if ($run->prepared_by === $user || $current->contains('approver_user_id', $user)) {
            throw ApiException::make('same_requester', 403);
        }
        $level = $current->count() + 1;
        $levels = $this->levels();

        return DB::transaction(function () use ($run, $decision, $comment, $user, $level, $levels) {
            PayrollApproval::create([
                'payroll_run_id' => $run->id, 'approval_level' => $level,
                'level_name' => ['fr' => "Validation niveau {$level}", 'en' => "Approval level {$level}"],
                'approver_user_id' => $user, 'decision' => $decision, 'comment' => $comment, 'decided_at' => now(),
                'totals_snapshot' => ['employee_count' => $run->employee_count, 'total_gross' => $run->total_gross,
                    'total_net' => $run->total_net, 'total_employer_cost' => $run->total_employer_cost],
            ]);
            if ($decision === 'approved' && $level >= $levels) {
                $run->update(['status' => 'approved', 'approved_by' => $user, 'approved_at' => now()]);
            } elseif ($decision === 'returned') {
                $run->update(['status' => 'calculated']);
            } elseif ($decision === 'rejected') {
                $run->update(['status' => 'cancelled']);
            }

            return $run->fresh();
        });
    }

    public function close(PayrollRun $run): PayrollRun
    {
        if ($run->status !== 'approved') {
            throw ApiException::make('invalid_transition', 409);
        }
        $period = $run->period;
        $unsynced = DB::select('select code from payroll_period_unsynced_nodes(?)', [$period->id]);
        if ($unsynced) {
            throw ApiException::make('edge_not_synced', 409, ['edge_nodes' => array_map(fn ($n) => $n->code, $unsynced)]);
        }

        try {
            return DB::transaction(function () use ($run, $period) {
                $run->update(['status' => 'closed', 'closed_by' => $this->tenant->userId(), 'closed_at' => now()]);
                $items = PayrollRunItem::query()->where('payroll_run_id', $run->id)->whereNotIn('status', ['excluded', 'cancelled'])->get();
                $start = $period->period_start->toDateString();
                $end = $period->period_end->toDateString();
                $employees = $items->pluck('employee_id')->all();

                // Régularisations consommées, présences et heures supplémentaires verrouillées.
                foreach ($items as $item) {
                    DB::table('payroll_adjustments')->where('employee_id', $item->employee_id)->where('target_period_id', $period->id)
                        ->where('status', 'approved')->whereIn('id', DB::table('payroll_calculations')->where('payroll_run_item_id', $item->id)
                        ->whereNotNull('payroll_adjustment_id')->select('payroll_adjustment_id'))
                        ->update(['status' => 'applied', 'applied_run_item_id' => $item->id, 'updated_at' => now()]);
                }
                if ($run->run_type === 'regular') {
                    DB::table('attendance_summaries')->whereIn('employee_id', $employees)->whereBetween('work_date', [$start, $end])
                        ->whereNull('locked_by_payroll_period_id')->update(['locked_by_payroll_period_id' => $period->id]);
                    DB::table('overtime_records')->whereIn('employee_id', $employees)->whereBetween('work_date', [$start, $end])
                        ->where('status', 'approved')->update(['status' => 'paid', 'payroll_period_id' => $period->id]);
                    $period->update(['status' => 'closed', 'closed_by' => $this->tenant->userId(), 'closed_at' => now()]);
                }
                $this->issuePayslips($run, $items);

                return $run->fresh();
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'RG016')) {
                throw ApiException::make('edge_not_synced', 409);
            }
            throw $e;
        }
    }

    /** Bulletins en français et en anglais, publiés dans le portail de l'agent. */
    private function issuePayslips(PayrollRun $run, $items): void
    {
        $period = $run->period;
        $n = 0;
        foreach ($items as $item) {
            $n++;
            $number = sprintf('%s-%d-%05d', $period->code, $run->run_number, $n);
            foreach (['fr', 'en'] as $language) {
                Payslip::create(['payroll_run_item_id' => $item->id, 'payslip_number' => $number, 'language' => $language,
                    'issued_at' => now(), 'is_published_to_employee' => true]);
            }
        }
    }
}
