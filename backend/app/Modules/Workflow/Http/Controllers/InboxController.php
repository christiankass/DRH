<?php

namespace App\Modules\Workflow\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Leave\Models\LeaveRequest;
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
    ];

    public function index(WorkflowService $workflow): JsonResponse
    {
        $employeeOf = fn (string $type, string $id) => isset(self::SUBJECTS[$type])
            ? DB::table(self::SUBJECTS[$type]['table'])->where('id', $id)->value('employee_id') : null;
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

        return response()->json(['data' => $items->sortBy('submitted_at')->values()]);
    }

    private function item(WorkflowInstance $instance, WorkflowService $workflow): ?array
    {
        if ($instance->subject_type === 'leave_request') {
            $request = LeaveRequest::query()->with(['employee.person', 'type'])->find($instance->subject_id);
            $step = $workflow->currentStep($instance);

            return $request ? $this->leaveItem($request, $step ? ['name_display' => $step->translate('name'), 'action_kind' => $step->action_kind] : null) : null;
        }

        return null;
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
