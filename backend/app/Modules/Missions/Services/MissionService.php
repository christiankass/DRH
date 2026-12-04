<?php

namespace App\Modules\Missions\Services;

use App\Modules\Attendance\Services\AttendanceEngine;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Missions\Models\Mission;
use App\Modules\Workflow\Services\WorkflowService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Cycle de vie d'un ordre de mission : soumission (circuit de validation paramétré ou décision
 * par les titulaires de missions.approve), départ, retour, clôture. Les participants ne peuvent
 * pas être engagés sur deux missions ni être en congé accordé sur la même période.
 */
class MissionService
{
    public const SUBJECT = 'mission';

    /** Missions qui mobilisent les participants (comptent dans les présences). */
    public const ACTIVE = ['approved', 'in_progress', 'completed', 'closed'];

    public function __construct(private readonly TenantContext $tenant, private readonly WorkflowService $workflow) {}

    /** Agent rattaché au compte demandeur (pour résoudre son supérieur dans le circuit). */
    public function requesterEmployee(Mission $mission): ?string
    {
        return $mission->requested_by ? DB::table('user_organizations')->where('organization_id', $this->tenant->organizationId())
            ->where('user_id', $mission->requested_by)->value('employee_id') : null;
    }

    /** Agents indisponibles sur la période (autre mission engagée ou congé accordé), par identifiant. */
    public function unavailable(array $employeeIds, string $from, string $to, ?string $exceptMissionId = null): array
    {
        if (! $employeeIds) {
            return [];
        }
        $missions = DB::table('mission_participants as p')->join('missions as m', 'm.id', '=', 'p.mission_id')
            ->whereIn('p.employee_id', $employeeIds)->whereIn('m.status', [...self::ACTIVE, 'submitted'])
            ->when($exceptMissionId, fn ($q) => $q->where('m.id', '<>', $exceptMissionId))
            ->where('m.departure_date', '<=', $to)->where('m.return_date', '>=', $from)->pluck('p.employee_id');
        $leaves = DB::table('leave_requests')->whereIn('employee_id', $employeeIds)->where('status', 'approved')
            ->where('start_date', '<=', $to)->where('end_date', '>=', $from)
            ->where(fn ($q) => $q->whereNull('actual_return_date')->orWhere('actual_return_date', '>', $from))->pluck('employee_id');

        return $missions->merge($leaves)->unique()->values()->all();
    }

    public function assertAvailable(array $employeeIds, string $from, string $to, ?string $exceptMissionId = null): void
    {
        $busy = $this->unavailable($employeeIds, $from, $to, $exceptMissionId);
        if ($busy) {
            throw ApiException::make('participant_unavailable', 409, ['employee_ids' => $busy]);
        }
    }

    public function submit(Mission $mission): Mission
    {
        if ($mission->status !== 'draft') {
            throw ApiException::make('invalid_transition', 409);
        }
        $participants = $mission->participants()->pluck('employee_id')->all();
        if (! $participants) {
            throw ApiException::make('mission_without_participants', 409);
        }
        $this->assertAvailable($participants, $mission->departure_date->toDateString(), $mission->return_date->toDateString(), $mission->id);

        return DB::transaction(function () use ($mission) {
            $days = $mission->departure_date->diffInDays($mission->return_date) + 1;
            $definition = $this->workflow->definitionFor(self::SUBJECT, null, ['mission_type' => $mission->mission_type, 'days' => $days]);
            $this->workflow->start(self::SUBJECT, $mission->id, $definition);
            $mission->update(['status' => 'submitted']);

            return $mission;
        });
    }

    /** Le demandeur et les participants ne valident jamais leur propre mission. */
    public function assertNotInvolved(Mission $mission): void
    {
        $own = $this->workflow->ownEmployeeId();
        if ($mission->requested_by === $this->tenant->userId()
            || ($own && $mission->participants()->where('employee_id', $own)->exists())) {
            throw ApiException::make('same_requester', 403);
        }
    }

    public function canDecide(Mission $mission): bool
    {
        if ($mission->status !== 'submitted') {
            return false;
        }
        $own = $this->workflow->ownEmployeeId();
        if ($mission->requested_by === $this->tenant->userId() || ($own && $mission->participants->contains('employee_id', $own))) {
            return false;
        }
        $instance = $this->workflow->current(self::SUBJECT, $mission->id);

        return $this->workflow->canAct($instance?->status === 'in_progress' ? $instance : null, $this->requesterEmployee($mission), 'missions.approve');
    }

    public function decide(Mission $mission, string $action, ?string $comment): Mission
    {
        if ($mission->status !== 'submitted') {
            throw ApiException::make('invalid_transition', 409);
        }
        $this->assertNotInvolved($mission);
        $instance = $this->workflow->current(self::SUBJECT, $mission->id);
        $instance = $instance?->status === 'in_progress' ? $instance : null;
        if (! $this->workflow->canAct($instance, $this->requesterEmployee($mission), 'missions.approve')) {
            throw ApiException::make('forbidden', 403);
        }

        return DB::transaction(function () use ($mission, $instance, $action, $comment) {
            $outcome = $instance ? $this->workflow->act($instance, $action, $comment) : ($action === 'approve' ? 'approved' : ($action === 'return' ? 'returned' : 'rejected'));
            match ($outcome) {
                'approved' => $mission->update(['status' => 'approved', 'approved_by' => $this->tenant->userId(), 'approved_at' => now()]),
                'rejected' => $mission->update(['status' => 'rejected']),
                'returned' => $mission->update(['status' => 'draft']),
                default => null,
            };
            if ($outcome === 'approved') {
                $this->refreshAttendance($mission);
            }

            return $mission->fresh();
        });
    }

    public function cancel(Mission $mission, ?string $comment): Mission
    {
        if (! in_array($mission->status, ['draft', 'submitted', 'approved'], true)) {
            throw ApiException::make('invalid_transition', 409);
        }

        return DB::transaction(function () use ($mission, $comment) {
            $this->workflow->cancel($this->workflow->current(self::SUBJECT, $mission->id), $comment);
            $wasActive = $mission->status === 'approved';
            $mission->update(['status' => 'cancelled']);
            if ($wasActive) {
                $this->refreshAttendance($mission);
            }

            return $mission;
        });
    }

    /** Recalcule les présences des participants sur la période écoulée de la mission. */
    public function refreshAttendance(Mission $mission): void
    {
        $to = min($mission->return_date->toDateString(), CarbonImmutable::today()->toDateString());
        $from = $mission->departure_date->toDateString();
        $ids = $mission->participants()->pluck('employee_id')->all();
        if ($ids && $from <= $to) {
            app(AttendanceEngine::class)->consolidate($ids, $from, $to);
        }
    }
}
