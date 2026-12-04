<?php

namespace App\Modules\Leave\Services;

use App\Modules\Attendance\Services\AttendanceEngine;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Leave\Models\LeaveMovement;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Models\LeaveType;
use App\Modules\Organization\Services\Settings;
use App\Modules\Workflow\Services\WorkflowService;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

/**
 * Congés et permissions (M08) : décompte des jours, contrôles d'éligibilité et de solde,
 * circuit de validation, registre des droits (RG013 : le solde est toujours la somme des
 * mouvements, jamais une valeur saisie). Les droits eux-mêmes sont paramétrés par
 * l'institution (D-CONG-1) : aucun nombre de jours n'est codé ici.
 */
class LeaveService
{
    public const SUBJECT = 'leave_request';

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly Settings $settings,
        private readonly WorkflowService $workflow,
    ) {}

    /**
     * Jours décomptés : jours ouvrables (dimanches, jours fériés et, sauf paramètre
     * leave.count_saturday, samedis exclus) ou calendaires ; demi-journées de début et de fin.
     */
    public function countDays(LeaveType $type, string $start, string $end, bool $startHalf = false, bool $endHalf = false): float
    {
        $from = CarbonImmutable::parse($start);
        $to = CarbonImmutable::parse($end);
        $countSaturday = (bool) $this->settings->get('leave.count_saturday', false, $start);
        $holidays = DB::table('public_holidays')->whereBetween('holiday_date', [$from->toDateString(), $to->toDateString()])
            ->whereNull('province_id')->pluck('holiday_date')->map(fn ($d) => substr((string) $d, 0, 10))->all();
        $counted = fn (CarbonImmutable $d) => $type->day_count_method === 'calendar_days'
            || (! $d->isSunday() && ($countSaturday || ! $d->isSaturday()) && ! in_array($d->toDateString(), $holidays, true));

        $days = 0.0;
        foreach (CarbonPeriod::create($from, $to) as $day) {
            $days += $counted(CarbonImmutable::parse($day)) ? 1 : 0;
        }
        if ($type->allows_half_day) {
            $days -= ($startHalf && $counted($from) ? 0.5 : 0) + ($endHalf && $counted($to) && ! $from->isSameDay($to) ? 0.5 : 0);
        }

        return max(0, $days);
    }

    /** Solde disponible d'un exercice (mouvements), diminué des demandes en cours de validation. */
    public function available(string $employeeId, string $leaveTypeId, int $year, ?string $exceptRequestId = null): float
    {
        $balance = (float) LeaveMovement::query()->where('employee_id', $employeeId)->where('leave_type_id', $leaveTypeId)
            ->where('leave_year', $year)->sum('days');
        $pending = (float) LeaveRequest::query()->where('employee_id', $employeeId)->where('leave_type_id', $leaveTypeId)
            ->whereIn('status', ['submitted', 'in_review'])->whereYear('start_date', $year)
            ->when($exceptRequestId, fn ($q) => $q->where('id', '<>', $exceptRequestId))->sum('days_requested');

        return round($balance - $pending, 2);
    }

    /** Contrôles avant soumission : éligibilité, durée maximale, justificatif, solde. */
    public function check(LeaveRequest $request): void
    {
        $type = $request->type;
        $employee = DB::table('employees as e')->join('people as p', 'p.id', '=', 'e.person_id')
            ->where('e.id', $request->employee_id)->first(['e.hire_date', 'e.lifecycle_status', 'p.sex']);
        $errors = [];
        if (! $type->is_active) {
            $errors['leave_type_id'][] = __('api.errors.leave_type_inactive');
        }
        if ($type->eligible_sex && $employee?->sex && $employee->sex !== $type->eligible_sex) {
            $errors['leave_type_id'][] = __('api.errors.leave_not_eligible');
        }
        if ($type->min_service_months && CarbonImmutable::parse($employee->hire_date)->addMonths($type->min_service_months)->gt($request->start_date)) {
            $errors['leave_type_id'][] = __('api.errors.leave_min_service', ['months' => $type->min_service_months]);
        }
        if ($type->max_consecutive_days && $request->days_requested > $type->max_consecutive_days) {
            $errors['end_date'][] = __('api.errors.leave_too_long', ['days' => $this->fmt($type->max_consecutive_days)]);
        }
        if ($type->requires_document && ! $request->supporting_document_id) {
            $errors['supporting_document_id'][] = __('api.errors.leave_document_required');
        }
        if ($type->tracks_balance) {
            $available = $this->available($request->employee_id, $type->id, (int) $request->start_date->format('Y'), $request->id);
            if ($request->days_requested > $available) {
                $errors['days_requested'][] = __('api.errors.leave_insufficient_balance', ['available' => $this->fmt($available)]);
            }
        }
        if ($errors) {
            throw ApiException::make('validation_failed', 422, $errors);
        }
    }

    private function fmt(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, ',', ' '), '0'), ',');
    }

    /** Soumission : contrôles puis lancement du circuit (statut in_review) ou attente de décision (submitted). */
    public function submit(LeaveRequest $request): LeaveRequest
    {
        if ($request->status !== 'draft') {
            throw ApiException::make('invalid_transition', 409);
        }
        $this->check($request);

        return DB::transaction(function () use ($request) {
            $definition = $this->workflow->definitionFor(self::SUBJECT, $request->type->workflow_definition_id,
                ['leave_type_id' => $request->leave_type_id, 'days' => $request->days_requested, 'category' => $request->type->category]);
            $instance = $this->workflow->start(self::SUBJECT, $request->id, $definition);
            $request->update(['status' => $instance ? 'in_review' : 'submitted', 'submitted_at' => now(),
                'reference_number' => $request->reference_number ?? $this->nextReference($request)]);

            return $request;
        });
    }

    /** Avis ou décision du valideur ; à la dernière étape, la demande est accordée et le solde débité. */
    public function decide(LeaveRequest $request, string $action, ?string $comment = null): LeaveRequest
    {
        if (! in_array($request->status, ['submitted', 'in_review'], true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        if ($request->created_by === $this->tenant->userId() || $request->employee_id === $this->workflow->ownEmployeeId()) {
            throw ApiException::make('same_requester', 403);
        }
        $instance = $this->workflow->current(self::SUBJECT, $request->id);
        $instance = $instance?->status === 'in_progress' ? $instance : null;
        if (! $this->workflow->canAct($instance, $request->employee_id, 'leave.approve')) {
            throw ApiException::make('forbidden', 403);
        }

        return DB::transaction(function () use ($request, $instance, $action, $comment) {
            $outcome = $instance ? $this->workflow->act($instance, $action, $comment) : ($action === 'approve' ? 'approved' : 'rejected');
            match ($outcome) {
                'approved' => $this->grant($request),
                'rejected' => $request->update(['status' => 'rejected', 'decided_by' => $this->tenant->userId(), 'decided_at' => now()]),
                'returned' => $request->update(['status' => 'draft']),
                default => null,
            };

            return $request->fresh();
        });
    }

    private function grant(LeaveRequest $request): void
    {
        $request->update(['status' => 'approved', 'decided_by' => $this->tenant->userId(), 'decided_at' => now()]);
        if ($request->type->tracks_balance) {
            LeaveMovement::create([
                'employee_id' => $request->employee_id, 'leave_type_id' => $request->leave_type_id, 'leave_year' => (int) $request->start_date->format('Y'),
                'movement_type' => 'consumption', 'days' => -$request->days_requested, 'leave_request_id' => $request->id,
                'effective_date' => $request->start_date->toDateString(), 'created_by' => $this->tenant->userId(),
            ]);
        }
        $this->refreshAttendance($request);
    }

    /** Annulation : une demande accordée et non commencée recrédite le solde. */
    public function cancel(LeaveRequest $request, ?string $comment = null): LeaveRequest
    {
        if (! in_array($request->status, ['draft', 'submitted', 'in_review', 'approved'], true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        if ($request->status === 'approved' && $request->start_date->lte(CarbonImmutable::today())) {
            throw ApiException::make('leave_already_started', 409);
        }

        return DB::transaction(function () use ($request, $comment) {
            $this->workflow->cancel($this->workflow->current(self::SUBJECT, $request->id), $comment);
            if ($request->status === 'approved') {
                $this->reverse($request, $request->days_requested, $comment ?? 'cancelled');
            }
            $request->update(['status' => 'cancelled']);
            $this->refreshAttendance($request);

            return $request;
        });
    }

    /** Rappel ou reprise anticipée : les jours non pris à partir de la date de reprise sont recrédités. */
    public function interrupt(LeaveRequest $request, string $returnDate, ?string $comment = null): LeaveRequest
    {
        $return = CarbonImmutable::parse($returnDate);
        if ($request->status !== 'approved' || $return->lte($request->start_date) || $return->gt($request->end_date)) {
            throw ApiException::make('invalid_transition', 409);
        }

        return DB::transaction(function () use ($request, $return, $comment) {
            $unused = $this->countDays($request->type, $return->toDateString(), $request->end_date->toDateString(), false, $request->end_half_day);
            if ($unused > 0) {
                $this->reverse($request, $unused, $comment ?? 'interrupted');
            }
            $request->update(['status' => 'interrupted', 'actual_return_date' => $return->toDateString()]);
            $this->refreshAttendance($request);

            return $request;
        });
    }

    private function reverse(LeaveRequest $request, float $days, string $reason): void
    {
        if ($request->type->tracks_balance && $days > 0) {
            LeaveMovement::create([
                'employee_id' => $request->employee_id, 'leave_type_id' => $request->leave_type_id, 'leave_year' => (int) $request->start_date->format('Y'),
                'movement_type' => 'reversal', 'days' => $days, 'leave_request_id' => $request->id,
                'effective_date' => now()->toDateString(), 'reason' => $reason, 'created_by' => $this->tenant->userId(),
            ]);
        }
    }

    /** Les journées de présence déjà passées tiennent compte du congé accordé ou annulé. */
    private function refreshAttendance(LeaveRequest $request): void
    {
        $to = min($request->end_date->toDateString(), now()->toDateString());
        if ($request->start_date->toDateString() <= $to) {
            app(AttendanceEngine::class)->consolidate([$request->employee_id], $request->start_date->toDateString(), $to);
        }
    }

    /** Référence de la demande : CONG-AAAA-00001, unique dans l'institution. */
    private function nextReference(LeaveRequest $request): string
    {
        $prefix = 'CONG-'.$request->start_date->format('Y').'-';
        $last = LeaveRequest::query()->where('reference_number', 'like', $prefix.'%')->orderByDesc('reference_number')->value('reference_number');

        return $prefix.str_pad((string) ($last ? ((int) substr($last, strlen($prefix))) + 1 : 1), 5, '0', STR_PAD_LEFT);
    }

    /**
     * Attribution annuelle des droits d'un type à tous les agents actifs éligibles (ou d'une
     * unité). Idempotente : un agent déjà doté pour l'exercice n'est pas doté une seconde fois.
     */
    public function grantYear(LeaveType $type, int $year, ?float $days = null, ?string $departmentId = null): int
    {
        $days ??= $type->entitlement_days;
        if (! $days || $days <= 0) {
            throw ApiException::make('validation_failed', 422, ['days' => [__('api.errors.leave_entitlement_missing')]]);
        }
        $employees = DB::table('employees as e')->join('people as p', 'p.id', '=', 'e.person_id')
            ->whereNull('e.deleted_at')->whereIn('e.lifecycle_status', ['active', 'pre_hire', 'suspended'])
            ->when($type->eligible_sex, fn ($q, $s) => $q->where('p.sex', $s))
            ->when($departmentId, fn ($q) => $q->whereIn('e.id', DB::table('employee_assignments')->where('department_id', $departmentId)
                ->where('is_primary', true)->whereNull('end_date')->select('employee_id')))
            ->whereNotIn('e.id', LeaveMovement::query()->where('leave_type_id', $type->id)->where('leave_year', $year)
                ->where('movement_type', 'grant')->select('employee_id'))
            ->pluck('e.id');

        foreach ($employees as $employeeId) {
            LeaveMovement::create(['employee_id' => $employeeId, 'leave_type_id' => $type->id, 'leave_year' => $year, 'movement_type' => 'grant',
                'days' => $days, 'effective_date' => "{$year}-01-01", 'reason' => 'annual_grant', 'created_by' => $this->tenant->userId()]);
        }

        return $employees->count();
    }

    /**
     * Clôture d'un exercice : le solde positif est reporté sur l'exercice suivant dans la limite
     * du type (ou du paramètre leave.max_carry_over_days) ; le reste expire. L'exercice clos est
     * soldé à zéro par des mouvements d'expiration motivés. Idempotente.
     */
    public function carryOver(LeaveType $type, int $fromYear): array
    {
        $limit = $type->max_carry_over_days ?? $this->settings->get('leave.max_carry_over_days');
        $balances = LeaveMovement::query()->where('leave_type_id', $type->id)->where('leave_year', $fromYear)
            ->groupBy('employee_id')->selectRaw('employee_id, sum(days) as balance')->get();
        $done = LeaveMovement::query()->where('leave_type_id', $type->id)->where('leave_year', $fromYear + 1)
            ->where('movement_type', 'carry_over')->pluck('employee_id')->all();
        $result = ['carried' => 0, 'expired' => 0];
        foreach ($balances as $row) {
            $balance = round((float) $row->balance, 2);
            if ($balance <= 0 || in_array($row->employee_id, $done, true)) {
                continue;
            }
            $carry = $limit === null ? $balance : min($balance, (float) $limit);
            if ($carry > 0) {
                LeaveMovement::create(['employee_id' => $row->employee_id, 'leave_type_id' => $type->id, 'leave_year' => $fromYear + 1,
                    'movement_type' => 'carry_over', 'days' => $carry, 'effective_date' => ($fromYear + 1).'-01-01', 'reason' => "carry_over {$fromYear}",
                    'created_by' => $this->tenant->userId()]);
                // Les jours reportés quittent l'exercice clos (le registre n'admet qu'un report positif).
                LeaveMovement::create(['employee_id' => $row->employee_id, 'leave_type_id' => $type->id, 'leave_year' => $fromYear,
                    'movement_type' => 'expiry', 'days' => -$carry, 'effective_date' => "{$fromYear}-12-31", 'reason' => 'carried_over_to '.($fromYear + 1),
                    'created_by' => $this->tenant->userId()]);
                $result['carried']++;
            }
            if ($balance - $carry > 0) {
                LeaveMovement::create(['employee_id' => $row->employee_id, 'leave_type_id' => $type->id, 'leave_year' => $fromYear,
                    'movement_type' => 'expiry', 'days' => -round($balance - $carry, 2), 'effective_date' => "{$fromYear}-12-31",
                    'reason' => 'carry_over_limit', 'created_by' => $this->tenant->userId()]);
                $result['expired']++;
            }
        }

        return $result;
    }
}
