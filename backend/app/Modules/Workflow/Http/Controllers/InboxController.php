<?php

namespace App\Modules\Workflow\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Missions\Models\Mission;
use App\Modules\Missions\Services\MissionService;
use App\Modules\Workflow\Models\WorkflowInstance;
use App\Modules\Workflow\Services\WorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Boîte de validation du compte connecté : objets en attente d'un avis ou d'une décision de sa
 * part, quel que soit le module (congés aujourd'hui, missions et autres circuits ensuite).
 */
class InboxController extends Controller
{
    /** Objets validables : table, permission de repli, lien de l'écran. */
    public const SUBJECTS = [
        'leave_request' => ['table' => 'leave_requests', 'permission' => 'leave.approve', 'path' => 'leave/requests'],
        'mission' => ['table' => 'missions', 'permission' => 'missions.approve', 'path' => 'missions/orders'],
    ];

    public function index(WorkflowService $workflow): JsonResponse
    {
        $missions = app(MissionService::class);
        $employeeOf = fn (string $type, string $id) => match ($type) {
            'mission' => ($m = Mission::query()->find($id)) ? $missions->requesterEmployee($m) : null,
            'leave_request' => DB::table('leave_requests')->where('id', $id)->value('employee_id'),
            default => null,
        };
        $items = $workflow->inbox($employeeOf, array_map(fn ($s) => $s['permission'], self::SUBJECTS))
            ->map(fn (WorkflowInstance $i) => $this->item($i, $workflow))->filter()->values();

        // Demandes sans circuit paramétré : décidées par les titulaires de la permission.
        if (Gate::allows('leave.approve')) {
            $own = $workflow->ownEmployeeId();
            LeaveRequest::query()->with(['employee.person', 'type'])->where('status', 'submitted')
                ->where('created_by', '<>', $this->tenant()->userId())->when($own, fn ($q) => $q->where('employee_id', '<>', $own))
                ->orderBy('submitted_at')->limit(200)->get()
                ->each(fn (LeaveRequest $r) => $items->push($this->leaveItem($r, null)));
        }

        // Missions soumises sans circuit : décidées par les titulaires de missions.approve.
        if (Gate::allows('missions.approve')) {
            Mission::query()->with('participants.employee.person')->where('status', 'submitted')
                ->whereNotExists(fn ($q) => $q->from('workflow_instances')->whereColumn('subject_id', 'missions.id')->where('subject_type', 'mission'))
                ->orderBy('updated_at')->limit(200)->get()
                ->filter(fn (Mission $m) => $missions->canDecide($m))
                ->each(fn (Mission $m) => $items->push($this->missionItem($m, null)));
        }

        return response()->json(['data' => $items->sortBy('submitted_at')->values()]);
    }

    private function item(WorkflowInstance $instance, WorkflowService $workflow): ?array
    {
        if ($instance->subject_type === 'leave_request') {
            $request = LeaveRequest::query()->with(['employee.person', 'type'])->find($instance->subject_id);
            $step = $workflow->currentStep($instance);

            return $request ? $this->leaveItem($request, $step ? ['name_display' => $step->translate('name'), 'action_kind' => $step->action_kind] : null) : null;
        }

        if ($instance->subject_type === 'mission') {
            $mission = Mission::query()->with('participants.employee.person')->find($instance->subject_id);
            $step = $workflow->currentStep($instance);

            return $mission ? $this->missionItem($mission, $step ? ['name_display' => $step->translate('name'), 'action_kind' => $step->action_kind] : null,
                $instance->started_at?->toIso8601String()) : null;
        }

        return null;
    }

    private function missionItem(Mission $m, ?array $step, ?string $submittedAt = null): array
    {
        $first = $m->participants->first()?->employee;

        return [
            'subject_type' => 'mission', 'subject_id' => $m->id, 'path' => self::SUBJECTS['mission']['path'].'/'.$m->id,
            'employee' => $first?->summary(), 'title' => $m->destination_text, 'reference' => $m->reference_number,
            'start_date' => $m->departure_date->toDateString(), 'end_date' => $m->return_date->toDateString(),
            'days' => $m->departure_date->diffInDays($m->return_date) + 1, 'reason' => $m->purpose, 'step' => $step,
            'participants' => $m->participants->count(), 'submitted_at' => $submittedAt ?? $m->updated_at?->toIso8601String(),
            'actions_path' => '/missions/'.$m->id,
        ];
    }

    private function leaveItem(LeaveRequest $r, ?array $step): array
    {
        return [
            'subject_type' => 'leave_request', 'subject_id' => $r->id, 'path' => self::SUBJECTS['leave_request']['path'].'/'.$r->id,
            'employee' => $r->employee?->summary(), 'title' => $r->type?->translate('name'), 'reference' => $r->reference_number,
            'start_date' => $r->start_date->toDateString(), 'end_date' => $r->end_date->toDateString(), 'days' => $r->days_requested,
            'reason' => $r->reason, 'step' => $step, 'submitted_at' => $r->submitted_at?->toIso8601String(),
            'actions_path' => '/leave-requests/'.$r->id,
        ];
    }
}
