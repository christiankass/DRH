<?php

namespace App\Modules\Career\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Career\Models\EmployeeAssignment;
use App\Modules\Career\Models\EmployeeGrade;
use App\Modules\Personnel\Http\Controllers\EmployeeController;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Historique complet de carrière d'un agent : affectations, grades (le dossier RH et le portail). */
class CareerHistoryController extends Controller
{
    public function show(string $id): JsonResponse
    {
        abort_unless(Gate::any(['careers.view', 'employees.view']), 403);

        return response()->json(['data' => $this->history(Employee::query()->findOrFail($id))]);
    }

    public function mine(): JsonResponse
    {
        $employee = EmployeeController::currentEmployee();

        return response()->json(['data' => $employee ? $this->history($employee) : null]);
    }

    private function history(Employee $employee): array
    {
        $ref = fn ($m, $label = 'name') => $m ? ['id' => $m->id, 'code' => $m->code ?? null, 'name_display' => $m->translate($label)] : null;

        return [
            'assignments' => EmployeeAssignment::query()->with(['department', 'position', 'site', 'supervisor.person'])
                ->where('employee_id', $employee->id)->where('status', '<>', 'cancelled')->orderByDesc('start_date')->get()
                ->map(fn ($a) => [
                    'id' => $a->id, 'start_date' => $a->start_date?->toDateString(), 'end_date' => $a->end_date?->toDateString(),
                    'department' => $ref($a->department), 'position' => $ref($a->position, 'title'), 'site' => $ref($a->site),
                    'supervisor' => $a->supervisor?->summary(), 'function_title' => $a->translate('function_title'),
                    'is_primary' => $a->is_primary, 'is_interim' => $a->is_interim, 'status' => $a->status, 'career_event_id' => $a->career_event_id,
                ])->values(),
            'grades' => EmployeeGrade::query()->with('grade')->where('employee_id', $employee->id)->orderByDesc('start_date')->get()
                ->map(fn ($g) => [
                    'id' => $g->id, 'grade' => $ref($g->grade), 'step' => $g->step,
                    'start_date' => $g->start_date?->toDateString(), 'end_date' => $g->end_date?->toDateString(),
                ])->values(),
        ];
    }
}
