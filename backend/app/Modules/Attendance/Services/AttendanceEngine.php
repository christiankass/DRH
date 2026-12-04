<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Models\AttendanceEvent;
use App\Modules\Attendance\Models\AttendanceSummary;
use App\Modules\Attendance\Models\OvertimeRecord;
use App\Modules\Attendance\Models\ShiftAssignment;
use App\Modules\Attendance\Models\WorkSchedule;
use App\Modules\Attendance\Models\WorkShift;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Organization\Services\Settings;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Moteur de temps (M07) : rapproche les pointages bruts de l'agent, écarte les doublons, puis
 * calcule une synthèse par agent et par jour à partir des plannings, horaires, jours fériés,
 * congés, missions et corrections validées. Les pointages bruts ne sont jamais modifiés (RG006) :
 * seuls leur rapprochement et leur statut de traitement évoluent.
 *
 * Les durées et tolérances viennent des horaires et des paramètres de l'institution
 * (décision D-TEMPS-1) : aucune règle officielle n'est codée ici.
 */
class AttendanceEngine
{
    /** Marge avant le début et après la fin d'un poste pour y rattacher un pointage. */
    private const WINDOW_BEFORE_HOURS = 4;

    private const WINDOW_AFTER_HOURS = 6;

    private ?string $timezone = null;

    public function __construct(private readonly TenantContext $tenant, private readonly Settings $settings) {}

    /** Heure saisie sans fuseau (formulaire) : interprétée dans le fuseau de l'institution. */
    public function toUtc(?string $value): ?string
    {
        return $value ? CarbonImmutable::parse($value, $this->timezone())->utc()->toIso8601String() : $value;
    }

    /** Horodatage présenté dans le fuseau de l'institution (ISO 8601 avec décalage). */
    public static function local(mixed $value): ?string
    {
        return $value ? CarbonImmutable::parse($value)->setTimezone(app(self::class)->timezone())->toIso8601String() : null;
    }

    public function timezone(): string
    {
        return $this->timezone ??= (string) (DB::table('organizations')->where('id', $this->tenant->organizationId())->value('timezone') ?: 'Africa/Kinshasa');
    }

    /**
     * Traitement des pointages en attente : rapprochement par identifiant de terminal
     * (enrôlement), détection des doublons dans la fenêtre paramétrée.
     *
     * @return array{valid: int, duplicate: int, unmatched: int}
     */
    public function processPending(?array $employeeIds = null): array
    {
        $window = (int) $this->settings->get('attendance.duplicate_window_seconds', 0);
        $counts = ['valid' => 0, 'duplicate' => 0, 'unmatched' => 0];
        $pending = AttendanceEvent::query()->whereIn('validation_status', ['pending', 'unmatched'])
            ->when($employeeIds, fn ($q) => $q->where(fn ($w) => $w->whereIn('employee_id', $employeeIds)->orWhereNull('employee_id')))
            ->orderBy('occurred_at')->limit(5000)->get();

        foreach ($pending as $event) {
            $employeeId = $event->employee_id ?? $this->matchEmployee($event);
            if (! $employeeId) {
                if ($event->validation_status !== 'unmatched') {
                    $event->update(['validation_status' => 'unmatched', 'processed_at' => now()]);
                }
                $counts['unmatched']++;

                continue;
            }
            $duplicate = $window > 0 && AttendanceEvent::query()->where('employee_id', $employeeId)
                ->where('id', '<>', $event->id)->where('event_type', $event->event_type)->where('validation_status', 'valid')
                ->whereBetween('occurred_at', [$event->occurred_at->copy()->subSeconds($window), $event->occurred_at->copy()->addSeconds($window)])
                ->exists();
            $status = $duplicate ? 'duplicate' : 'valid';
            $event->update(['employee_id' => $employeeId, 'validation_status' => $status, 'processed_at' => now()]);
            $counts[$status]++;
        }

        return $counts;
    }

    private function matchEmployee(AttendanceEvent $event): ?string
    {
        if (! $event->external_user_ref) {
            return null;
        }
        $at = $event->occurred_at;

        return DB::table('employee_device_enrollments')->where('external_user_ref', $event->external_user_ref)
            ->where(fn ($q) => $q->whereNull('attendance_device_id')->orWhere('attendance_device_id', $event->attendance_device_id))
            ->where(fn ($q) => $q->whereNull('revoked_at')->orWhere('revoked_at', '>', $at))
            ->orderByRaw('attendance_device_id IS NULL')->value('employee_id');
    }

    /**
     * Calcul (ou recalcul) des synthèses journalières d'agents sur une période. Les journées
     * déjà consommées par une paie restent figées.
     *
     * @param  list<string>  $employeeIds
     * @return int nombre de journées calculées
     */
    public function consolidate(array $employeeIds, string $from, string $to): int
    {
        $this->processPending($employeeIds);
        $count = 0;
        $period = CarbonPeriod::create($from, $to);
        foreach (array_chunk($employeeIds, 200) as $chunk) {
            $employees = DB::table('employees')->whereIn('id', $chunk)->get(['id', 'hire_date', 'exited_at'])->keyBy('id');
            foreach ($chunk as $employeeId) {
                $employee = $employees[$employeeId] ?? null;
                if (! $employee) {
                    continue;
                }
                foreach ($period as $day) {
                    $date = CarbonImmutable::parse($day->toDateString(), $this->timezone());
                    if ($date->toDateString() < $employee->hire_date || ($employee->exited_at && $date->toDateString() > $employee->exited_at)) {
                        continue;
                    }
                    if ($this->computeDay($employeeId, $date)) {
                        $count++;
                    }
                }
            }
        }

        return $count;
    }

    /** Agents actifs d'une unité (ou de toute l'institution). @return list<string> */
    public function employeesFor(?string $departmentId = null, ?string $employeeId = null): array
    {
        if ($employeeId) {
            return [$employeeId];
        }

        return DB::table('employees')->whereNull('deleted_at')->whereNotIn('lifecycle_status', ['exited'])
            ->when($departmentId, fn ($q) => $q->whereIn('id', DB::table('employee_assignments')
                ->where('department_id', $departmentId)->where('is_primary', true)->whereNull('end_date')->select('employee_id')))
            ->pluck('id')->all();
    }

    /** Synthèse d'une journée ; false si la journée est verrouillée par la paie. */
    public function computeDay(string $employeeId, CarbonImmutable $date): bool
    {
        $existing = AttendanceSummary::query()->where('employee_id', $employeeId)->where('work_date', $date->toDateString())->first();
        if ($existing?->locked_by_payroll_period_id) {
            return false;
        }

        $plan = $this->plannedShift($employeeId, $date);
        $context = $this->dayContext($employeeId, $date);
        [$windowStart, $windowEnd] = $plan['starts_at']
            ? [$plan['starts_at']->subHours(self::WINDOW_BEFORE_HOURS), $plan['ends_at']->addHours(self::WINDOW_AFTER_HOURS)]
            : [$date->startOfDay(), $date->endOfDay()];
        $events = $this->effectiveEvents($employeeId, $date, $windowStart, $windowEnd);

        $checkIns = $events->where('type', 'check_in')->pluck('at');
        $checkOuts = $events->where('type', 'check_out')->pluck('at');
        $firstIn = $checkIns->min();
        $lastOut = $checkOuts->max();
        $worked = 0;
        if ($firstIn && $lastOut && $lastOut > $firstIn) {
            $worked = intdiv($lastOut->getTimestamp() - $firstIn->getTimestamp(), 60) - $this->breakMinutes($events);
            $worked = max(0, $worked);
        }

        $scheduled = $plan['minutes'];
        $tolerance = $plan['tolerance'] ?? (int) $this->settings->get('attendance.late_tolerance_minutes', 0, $date->toDateString());
        $late = 0;
        $early = 0;
        if ($plan['starts_at'] && $firstIn) {
            $diff = intdiv($firstIn->getTimestamp() - $plan['starts_at']->getTimestamp(), 60);
            $late = $diff > $tolerance ? $diff : 0;
        }
        if ($plan['ends_at'] && $lastOut) {
            $early = max(0, intdiv($plan['ends_at']->getTimestamp() - $lastOut->getTimestamp(), 60));
        }
        $hasEvents = $events->isNotEmpty();
        $workedDay = $plan['working'] && ! $context['holiday'];
        $overtime = $worked > 0 ? ($workedDay ? max(0, $worked - $scheduled) : $worked) : 0;

        $status = match (true) {
            $context['leave'] => 'on_leave',
            $context['mission'] => 'on_mission',
            $context['holiday'] && ! $hasEvents => 'holiday',
            ! $plan['working'] && ! $hasEvents => 'rest_day',
            $context['excused'] && (! $hasEvents || $late > 0 || ! $firstIn || ! $lastOut) => 'excused',
            ! $hasEvents => 'absent',
            ! $firstIn || ! $lastOut => 'incomplete',
            $late > 0 => 'late',
            default => 'present',
        };
        if (in_array($status, ['on_leave', 'on_mission', 'holiday', 'rest_day', 'excused'], true)) {
            $late = $status === 'excused' ? 0 : $late;
        }

        $values = [
            'shift_assignment_id' => $plan['assignment_id'],
            'first_in_at' => $firstIn?->toIso8601String(), 'last_out_at' => $lastOut?->toIso8601String(),
            'scheduled_minutes' => $workedDay ? $scheduled : 0, 'worked_minutes' => $worked,
            'late_minutes' => $late, 'early_leave_minutes' => $status === 'excused' ? 0 : $early, 'overtime_minutes' => $overtime,
            'day_status' => $status,
        ];

        DB::transaction(function () use ($existing, $employeeId, $date, $values) {
            if ($existing) {
                $changed = collect($values)->contains(fn ($v, $k) => (string) $this->comparable($existing->getRawOriginal($k)) !== (string) $this->comparable($v));
                $existing->fill($values + ['computed_at' => now()]);
                if ($changed) {
                    $existing->fill(['validated_by' => null, 'validated_at' => null]);
                }
                $existing->save();
            } else {
                AttendanceSummary::create($values + ['employee_id' => $employeeId, 'work_date' => $date->toDateString(), 'computed_at' => now()]);
            }
            $this->syncOvertime($employeeId, $date->toDateString(), $values['overtime_minutes']);
        });

        return true;
    }

    private function comparable(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        return preg_match('/^\d{4}-\d{2}-\d{2}[ T]/', (string) $value) ? (string) CarbonImmutable::parse($value)->getTimestamp() : (string) $value;
    }

    /** Heures supplémentaires calculées en attente de validation (celles déjà traitées restent). */
    private function syncOvertime(string $employeeId, string $date, int $minutes): void
    {
        $record = OvertimeRecord::query()->where('employee_id', $employeeId)->where('work_date', $date)->where('source', 'computed')->first();
        if ($record && $record->status !== 'pending') {
            return;
        }
        if ($minutes <= 0) {
            $record?->delete();

            return;
        }
        $record ? $record->update(['minutes' => $minutes])
            : OvertimeRecord::create(['employee_id' => $employeeId, 'work_date' => $date, 'minutes' => $minutes, 'source' => 'computed', 'status' => 'pending']);
    }

    /**
     * Poste prévu : planning nominatif, sinon horaire de référence de l'agent (modèle
     * hebdomadaire), sinon heures par défaut de l'institution du lundi au vendredi.
     *
     * @return array{working: bool, minutes: int, starts_at: ?CarbonImmutable, ends_at: ?CarbonImmutable, tolerance: ?int, assignment_id: ?string}
     */
    public function plannedShift(string $employeeId, CarbonImmutable $date): array
    {
        $none = ['working' => false, 'minutes' => 0, 'starts_at' => null, 'ends_at' => null, 'tolerance' => null, 'assignment_id' => null];
        $assignment = ShiftAssignment::query()->with('shift.schedule')->where('employee_id', $employeeId)
            ->where('work_date', $date->toDateString())->where('status', '<>', 'cancelled')->orderBy('starts_at')->first();
        if ($assignment) {
            return [
                'working' => true, 'minutes' => $this->shiftMinutes($assignment->shift, $assignment->starts_at, $assignment->ends_at),
                'starts_at' => CarbonImmutable::parse($assignment->starts_at)->setTimezone($this->timezone()),
                'ends_at' => CarbonImmutable::parse($assignment->ends_at)->setTimezone($this->timezone()),
                'tolerance' => $assignment->shift?->schedule?->late_tolerance_minutes, 'assignment_id' => $assignment->id,
            ];
        }

        $scheduleId = DB::table('employee_schedules')->where('employee_id', $employeeId)->where('start_date', '<=', $date->toDateString())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $date->toDateString()))->value('work_schedule_id');
        if ($scheduleId) {
            $schedule = WorkSchedule::query()->find($scheduleId);
            $code = $schedule?->weekly_pattern[strtolower($date->format('D'))] ?? null;
            $shift = $code ? WorkShift::query()->where('work_schedule_id', $scheduleId)->where('code', $code)->first() : null;
            if (! $shift) {
                return $none + ['tolerance' => $schedule?->late_tolerance_minutes];
            }
            [$start, $end] = $this->shiftBounds($date, $shift->start_time, $shift->end_time, $shift->crosses_midnight, $shift->duration_minutes);

            return ['working' => true, 'minutes' => $this->shiftMinutes($shift, $start, $end), 'starts_at' => $start, 'ends_at' => $end,
                'tolerance' => $schedule->late_tolerance_minutes, 'assignment_id' => null];
        }

        if ($date->isWeekend()) {
            return $none;
        }
        $startTime = $this->settings->get('attendance.default_start_time', null, $date->toDateString());
        $endTime = $this->settings->get('attendance.default_end_time', null, $date->toDateString());
        if (! $startTime || ! $endTime) {
            // Jour ouvré sans horaire paramétré : présence attendue, sans durée de référence.
            return ['working' => true] + array_slice($none, 1, null, true);
        }
        [$start, $end] = $this->shiftBounds($date, $startTime, $endTime, $endTime <= $startTime, null);

        return ['working' => true, 'minutes' => intdiv($end->getTimestamp() - $start->getTimestamp(), 60), 'starts_at' => $start, 'ends_at' => $end,
            'tolerance' => null, 'assignment_id' => null];
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function shiftBounds(CarbonImmutable $date, string $startTime, string $endTime, bool $crossesMidnight, ?int $durationMinutes): array
    {
        $start = CarbonImmutable::parse($date->toDateString().' '.$startTime, $this->timezone());
        if ($durationMinutes === 1440) {
            return [$start, $start->addDay()];
        }
        $end = CarbonImmutable::parse($date->toDateString().' '.$endTime, $this->timezone());

        return [$start, $crossesMidnight || $end <= $start ? $end->addDay() : $end];
    }

    private function shiftMinutes(?WorkShift $shift, mixed $start, mixed $end): int
    {
        $span = intdiv(CarbonImmutable::parse($end)->getTimestamp() - CarbonImmutable::parse($start)->getTimestamp(), 60);

        return max(0, ($shift?->duration_minutes ?? $span) - ($shift?->break_minutes ?? 0));
    }

    /** @return array{holiday: bool, leave: bool, mission: bool, excused: bool} */
    private function dayContext(string $employeeId, CarbonImmutable $date): array
    {
        $d = $date->toDateString();

        return [
            'holiday' => DB::table('public_holidays')->where('holiday_date', $d)->whereNull('province_id')->exists(),
            'leave' => DB::table('leave_requests')->where('employee_id', $employeeId)->whereIn('status', ['approved', 'interrupted'])
                ->where('start_date', '<=', $d)->where('end_date', '>=', $d)
                ->where(fn ($q) => $q->whereNull('actual_return_date')->orWhere('actual_return_date', '>', $d))->exists(),
            'mission' => DB::table('mission_participants as p')->join('missions as m', 'm.id', '=', 'p.mission_id')
                ->where('p.employee_id', $employeeId)->whereIn('m.status', ['approved', 'in_progress', 'completed', 'closed'])
                ->where('m.departure_date', '<=', $d)->where('m.return_date', '>=', $d)->exists(),
            'excused' => DB::table('attendance_adjustments')->where('employee_id', $employeeId)->where('work_date', $d)
                ->where('adjustment_type', 'excuse')->where('status', 'approved')->exists()
                || DB::table('absence_records')->where('employee_id', $employeeId)->where('is_justified', true)
                    ->where('start_at', '<', $date->endOfDay())->where('end_at', '>', $date->startOfDay())->exists(),
        ];
    }

    /**
     * Pointages retenus pour la journée : pointages bruts valides, corrigés par les corrections
     * approuvées (annulation, changement d'heure ou de type, ajout d'un pointage oublié).
     *
     * @return Collection<int, array{type: string, at: CarbonImmutable}>
     */
    private function effectiveEvents(string $employeeId, CarbonImmutable $date, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $adjustments = DB::table('attendance_adjustments')->where('employee_id', $employeeId)->where('status', 'approved')
            ->where('work_date', $date->toDateString())->orderBy('decided_at')->get();
        $byEvent = $adjustments->whereNotNull('attendance_event_id')->groupBy('attendance_event_id');
        $adjustedIds = $byEvent->keys()->all();

        $events = AttendanceEvent::query()->where('employee_id', $employeeId)->where('validation_status', 'valid')
            ->where(fn ($q) => $q->whereBetween('occurred_at', [$from, $to])->orWhereIn('id', $adjustedIds ?: ['00000000-0000-0000-0000-000000000000']))
            ->orderBy('occurred_at')->get();

        $result = collect();
        foreach ($events as $event) {
            $type = $event->event_type;
            $at = CarbonImmutable::parse($event->occurred_at)->setTimezone($this->timezone());
            foreach ($byEvent[$event->id] ?? [] as $adj) {
                if ($adj->adjustment_type === 'void_event') {
                    continue 2;
                }
                if ($adj->adjustment_type === 'change_time' && $adj->corrected_occurred_at) {
                    $at = CarbonImmutable::parse($adj->corrected_occurred_at)->setTimezone($this->timezone());
                }
                if ($adj->adjustment_type === 'change_type' && $adj->corrected_event_type) {
                    $type = $adj->corrected_event_type;
                }
            }
            $result->push(['type' => $type, 'at' => $at]);
        }
        foreach ($adjustments->where('adjustment_type', 'add_event') as $adj) {
            $result->push(['type' => $adj->corrected_event_type ?: 'check_in', 'at' => CarbonImmutable::parse($adj->corrected_occurred_at)->setTimezone($this->timezone())]);
        }

        return $result->sortBy(fn ($e) => $e['at']->getTimestamp())->values();
    }

    /** Pauses enregistrées (début et fin de pause appariés). */
    private function breakMinutes(Collection $events): int
    {
        $minutes = 0;
        $start = null;
        foreach ($events as $e) {
            if ($e['type'] === 'break_start') {
                $start = $e['at'];
            } elseif ($e['type'] === 'break_end' && $start) {
                $minutes += intdiv($e['at']->getTimestamp() - $start->getTimestamp(), 60);
                $start = null;
            }
        }

        return $minutes;
    }
}
