<?php

namespace App\Modules\Leave\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Leave\Models\LeaveRequest;
use App\Modules\Leave\Services\LeaveService;
use App\Modules\Personnel\Http\Controllers\EmployeeController;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Portail agent : mes soldes, mes demandes de congé, nouvelle demande. */
class MyLeaveController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $employee = $this->employee();
        $data = $request->validate(['year' => ['nullable', 'integer', 'between:2000,2100']]);
        $year = (int) ($data['year'] ?? now()->year);
        $requests = LeaveRequest::query()->with('type')->where('employee_id', $employee->id)->orderByDesc('start_date')->limit(100)->get();

        return response()->json(['data' => [
            'year' => $year,
            'balances' => LeaveBalanceController::balances(['year' => $year, 'employee_id' => $employee->id]),
            'requests' => $requests->map(fn (LeaveRequest $r) => [
                'id' => $r->id, 'reference_number' => $r->reference_number, 'leave_type' => ['id' => $r->leave_type_id, 'name_display' => $r->type?->translate('name')],
                'start_date' => $r->start_date->toDateString(), 'end_date' => $r->end_date->toDateString(), 'days_requested' => $r->days_requested,
                'status' => $r->status, 'reason' => $r->reason,
            ])->values(),
        ]]);
    }

    /** Nouvelle demande ; soumise directement sauf « draft » demandé. */
    public function store(Request $request, LeaveService $service): JsonResponse
    {
        $employee = $this->employee();
        $data = $request->validate(LeaveRequestController::requestRules(null, $this->tenant()->organizationId()) + ['draft' => ['sometimes', 'boolean']]);
        $draft = (bool) ($data['draft'] ?? false);
        unset($data['draft']);
        $data = LeaveRequestController::prepareRequest($data + ['employee_id' => $employee->id], null, $this->tenant()->userId());
        $leave = LeaveRequest::create($data);
        if (! $draft) {
            try {
                $service->submit($leave);
            } catch (ApiException $e) {
                $leave->delete(); // contrôles refusés : rien n'est conservé

                throw $e;
            }
        }

        return response()->json(['data' => ['id' => $leave->id, 'status' => $leave->fresh()->status, 'days_requested' => $leave->days_requested,
            'reference_number' => $leave->fresh()->reference_number]], 201);
    }

    private function employee(): Employee
    {
        return EmployeeController::currentEmployee() ?? throw ApiException::make('no_employee_record', 404);
    }
}
