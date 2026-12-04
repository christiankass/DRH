<?php

namespace App\Modules\Workflow\Services;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Workflow\Models\WorkflowAction;
use App\Modules\Workflow\Models\WorkflowDefinition;
use App\Modules\Workflow\Models\WorkflowInstance;
use App\Modules\Workflow\Models\WorkflowStep;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Moteur des circuits de validation (§6, niveau Enterprise) : choisit le circuit applicable,
 * détermine qui peut agir à l'étape en cours (supérieur, chef d'unité, rôle, personne désignée)
 * et journalise chaque avis ou décision (workflow_actions, ajout seul).
 *
 * Sans circuit paramétré, l'objet est décidé en une étape par un titulaire de la permission
 * de validation du module. Le demandeur ne valide jamais sa propre demande.
 */
class WorkflowService
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * Circuit applicable : celui désigné explicitement, sinon le circuit actif le plus récent du
     * type d'objet dont les conditions correspondent (ex. {"leave_type_ids": [...], "min_days": 10}).
     */
    public function definitionFor(string $subjectType, ?string $definitionId = null, array $context = []): ?WorkflowDefinition
    {
        if ($definitionId) {
            return WorkflowDefinition::query()->where('id', $definitionId)->where('is_active', true)->first();
        }

        return WorkflowDefinition::query()->where('subject_type', $subjectType)->where('is_active', true)
            ->whereHas('steps')->orderByDesc('version')->get()
            ->first(fn (WorkflowDefinition $d) => $this->matches($d->conditions ?? [], $context));
    }

    private function matches(array $conditions, array $context): bool
    {
        foreach ($conditions as $key => $expected) {
            $ok = match ($key) {
                'min_days' => ($context['days'] ?? 0) >= (float) $expected,
                'max_days' => ($context['days'] ?? 0) <= (float) $expected,
                default => str_ends_with($key, '_ids')
                    ? in_array($context[substr($key, 0, -1)] ?? null, (array) $expected, true)
                    : ($context[$key] ?? null) == $expected,
            };
            if (! $ok) {
                return false;
            }
        }

        return true;
    }

    public function start(string $subjectType, string $subjectId, ?WorkflowDefinition $definition): ?WorkflowInstance
    {
        if (! $definition) {
            return null;
        }
        $first = $definition->steps()->min('step_order');

        return WorkflowInstance::create([
            'workflow_definition_id' => $definition->id, 'subject_type' => $subjectType, 'subject_id' => $subjectId,
            'status' => 'in_progress', 'current_step_order' => $first, 'started_by' => $this->tenant->userId(), 'started_at' => now(),
        ]);
    }

    public function current(string $subjectType, string $subjectId): ?WorkflowInstance
    {
        return WorkflowInstance::query()->where('subject_type', $subjectType)->where('subject_id', $subjectId)
            ->orderByDesc('started_at')->first();
    }

    public function currentStep(WorkflowInstance $instance): ?WorkflowStep
    {
        return WorkflowStep::query()->where('workflow_definition_id', $instance->workflow_definition_id)
            ->where('step_order', $instance->current_step_order)->first();
    }

    /**
     * Le compte connecté peut-il agir à l'étape en cours ? $employeeId est l'agent concerné
     * (pour résoudre son supérieur et son chef d'unité) ; $fallbackPermission est la permission
     * de validation du module, utilisée s'il n'y a pas de circuit ou si l'approbateur prévu
     * n'existe pas (poste vacant).
     */
    public function canAct(?WorkflowInstance $instance, ?string $employeeId, string $fallbackPermission): bool
    {
        $userId = $this->tenant->userId();
        if (! $instance) {
            return Gate::allows($fallbackPermission);
        }
        if ($instance->status !== 'in_progress') {
            return false;
        }
        $approvers = $this->approversFor($this->currentStep($instance), $employeeId);

        return $approvers === null ? Gate::allows($fallbackPermission) : $approvers->contains($userId);
    }

    /** Comptes habilités pour une étape ; null si personne ne peut être désigné (repli sur la permission). */
    public function approversFor(?WorkflowStep $step, ?string $employeeId): ?Collection
    {
        if (! $step) {
            return null;
        }
        $org = $this->tenant->organizationId();
        $users = match ($step->approver_type) {
            'user' => collect([$step->approver_user_id]),
            'role' => DB::table('user_role_assignments')->where('organization_id', $org)->where('role_id', $step->approver_role_id)
                ->where('valid_from', '<=', now()->toDateString())->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', now()->toDateString()))
                ->pluck('user_id'),
            'supervisor' => $this->usersOfEmployees(array_filter([$this->supervisorOf($employeeId) ?? $this->unitHeadOf($employeeId)])),
            'unit_head' => $this->usersOfEmployees(array_filter([$this->unitHeadOf($employeeId)])),
            default => collect(),
        };
        $users = $users->filter()->unique()->values();

        return $users->isEmpty() ? null : $users;
    }

    private function supervisorOf(?string $employeeId): ?string
    {
        return $employeeId ? DB::table('employee_assignments')->where('employee_id', $employeeId)->where('is_primary', true)
            ->whereNull('end_date')->value('supervisor_employee_id') : null;
    }

    /** Titulaire d'un poste de responsable (is_unit_head) dans l'unité de l'agent (autre que lui). */
    private function unitHeadOf(?string $employeeId): ?string
    {
        if (! $employeeId) {
            return null;
        }
        $department = DB::table('employee_assignments')->where('employee_id', $employeeId)->where('is_primary', true)
            ->whereNull('end_date')->value('department_id');

        return $department ? DB::table('employee_assignments as a')->join('positions as p', 'p.id', '=', 'a.position_id')
            ->where('a.department_id', $department)->where('p.is_unit_head', true)->whereNull('a.end_date')
            ->where('a.employee_id', '<>', $employeeId)->value('a.employee_id') : null;
    }

    private function usersOfEmployees(array $employeeIds): Collection
    {
        return DB::table('user_organizations')->where('organization_id', $this->tenant->organizationId())
            ->whereIn('employee_id', $employeeIds)->where('status', 'active')->pluck('user_id');
    }

    /**
     * Avis ou décision à l'étape en cours. Renvoie l'état de l'instance après l'action :
     * in_progress (étape suivante), approved (dernière étape validée), rejected, returned.
     */
    public function act(WorkflowInstance $instance, string $action, ?string $comment = null): string
    {
        if ($instance->status !== 'in_progress') {
            throw ApiException::make('invalid_transition', 409);
        }
        WorkflowAction::create([
            'workflow_instance_id' => $instance->id, 'step_order' => $instance->current_step_order,
            'actor_user_id' => $this->tenant->userId(), 'action' => $action, 'comment' => $comment, 'acted_at' => now(),
        ]);
        if ($action === 'approve') {
            $next = WorkflowStep::query()->where('workflow_definition_id', $instance->workflow_definition_id)
                ->where('step_order', '>', $instance->current_step_order)->min('step_order');
            $next ? $instance->update(['current_step_order' => $next])
                : $instance->update(['status' => 'approved', 'completed_at' => now()]);

            return $next ? 'in_progress' : 'approved';
        }
        $status = $action === 'reject' ? 'rejected' : 'cancelled';
        $instance->update(['status' => $status, 'completed_at' => now()]);

        return $action === 'return' ? 'returned' : $status;
    }

    public function cancel(?WorkflowInstance $instance, ?string $comment = null): void
    {
        if ($instance?->status === 'in_progress') {
            $this->act($instance, 'cancel', $comment);
        }
    }

    /** Historique lisible d'un objet : étapes et actions. */
    public function history(string $subjectType, string $subjectId): ?array
    {
        $instance = $this->current($subjectType, $subjectId);
        if (! $instance) {
            return null;
        }
        $steps = WorkflowStep::query()->where('workflow_definition_id', $instance->workflow_definition_id)->orderBy('step_order')->get();
        $actions = DB::table('workflow_actions as a')->leftJoin('users as u', 'u.id', '=', 'a.actor_user_id')
            ->where('a.workflow_instance_id', $instance->id)->orderBy('a.acted_at')
            ->get(['a.step_order', 'a.action', 'a.comment', 'a.acted_at', 'u.display_name']);

        return [
            'status' => $instance->status, 'current_step_order' => $instance->current_step_order,
            'steps' => $steps->map(fn ($s) => ['step_order' => $s->step_order, 'name_display' => $s->translate('name'),
                'approver_type' => $s->approver_type, 'action_kind' => $s->action_kind])->values(),
            'actions' => $actions->map(fn ($a) => ['step_order' => $a->step_order, 'action' => $a->action, 'comment' => $a->comment,
                'actor' => $a->display_name, 'acted_at' => CarbonImmutable::parse($a->acted_at)->toIso8601String()])->values(),
        ];
    }

    /**
     * Instances en attente d'une action du compte connecté (boîte de validation).
     *
     * @param  callable(string $subjectType, string $subjectId): ?string  $employeeOf  agent concerné par l'objet
     */
    public function inbox(callable $employeeOf, array $fallbackPermissions = []): Collection
    {
        return WorkflowInstance::query()->where('status', 'in_progress')->orderBy('started_at')->limit(500)->get()
            ->filter(function (WorkflowInstance $i) use ($employeeOf, $fallbackPermissions) {
                $employeeId = $employeeOf($i->subject_type, $i->subject_id);
                if ($employeeId && $employeeId === $this->ownEmployeeId()) {
                    return false;
                }

                return $this->canAct($i, $employeeId, $fallbackPermissions[$i->subject_type] ?? '__none__');
            })->values();
    }

    public function ownEmployeeId(): ?string
    {
        return DB::table('user_organizations')->where('organization_id', $this->tenant->organizationId())
            ->where('user_id', $this->tenant->userId())->value('employee_id');
    }
}
