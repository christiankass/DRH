<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Models\AttendanceAdjustment;
use App\Modules\Attendance\Models\AttendanceEvent;
use App\Modules\Attendance\Models\AttendanceSummary;
use App\Modules\Attendance\Services\AttendanceEngine;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Organization\Services\Settings;
use App\Modules\Personnel\Http\Controllers\EmployeeController;
use App\Modules\Personnel\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Portail agent : mes présences du mois, pointage Web (si l'institution l'autorise), mes demandes de correction. */
class MyAttendanceController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $employee = $this->employee();
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $engine = app(AttendanceEngine::class);
        $month = CarbonImmutable::parse(($data['month'] ?? now($engine->timezone())->format('Y-m')).'-01', $engine->timezone());

        $summaries = AttendanceSummary::query()->where('employee_id', $employee->id)
            ->whereBetween('work_date', [$month->toDateString(), $month->endOfMonth()->toDateString()])->orderBy('work_date')->get();
        $events = AttendanceEvent::query()->where('employee_id', $employee->id)
            ->whereBetween('occurred_at', [$month->startOfDay(), $month->endOfMonth()->endOfDay()])->orderByDesc('occurred_at')->limit(200)->get();
        $adjustments = AttendanceAdjustment::query()->where('employee_id', $employee->id)->orderByDesc('requested_at')->limit(50)->get();

        return response()->json(['data' => [
            'month' => $month->format('Y-m'),
            'web_check_in' => (bool) app(Settings::class)->get('attendance.web_check_in', false),
            'summaries' => $summaries->map(fn ($s) => AttendanceSummaryController::present($s))->values(),
            'events' => $events->map(fn ($e) => AttendanceEventController::present($e))->values(),
            'adjustments' => $adjustments->map(fn ($a) => [
                'id' => $a->id, 'work_date' => $a->work_date?->toDateString(), 'adjustment_type' => $a->adjustment_type, 'reason' => $a->reason,
                'corrected_occurred_at' => AttendanceEngine::local($a->corrected_occurred_at), 'status' => $a->status,
            ])->values(),
        ]]);
    }

    /** Pointage Web (capture « web ») : seulement si le paramètre attendance.web_check_in est activé. */
    public function check(Request $request): JsonResponse
    {
        $employee = $this->employee();
        if (! app(Settings::class)->get('attendance.web_check_in', false)) {
            throw ApiException::make('web_check_in_disabled', 403);
        }
        $data = $request->validate(['event_type' => ['required', Rule::in(['check_in', 'check_out', 'break_start', 'break_end'])]]);
        $event = (new AttendanceEventController)->record([
            'employee_id' => $employee->id, 'event_type' => $data['event_type'], 'capture_method' => 'web', 'occurred_at' => now(),
            'payload' => ['ip' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 200)],
        ]);

        return response()->json(['data' => AttendanceEventController::present($event->fresh())], 201);
    }

    /** Demande de correction par l'agent (validée par une autre personne). */
    public function requestAdjustment(Request $request): JsonResponse
    {
        $employee = $this->employee();
        $data = $request->validate(AttendanceAdjustmentController::adjustmentRules(null, $this->tenant()->organizationId()));
        $data = AttendanceAdjustmentController::prepareRequest($data + ['employee_id' => $employee->id], $this->tenant()->userId());
        $adjustment = AttendanceAdjustment::create($data);

        return response()->json(['data' => ['id' => $adjustment->id, 'status' => $adjustment->status]], 201);
    }

    private function employee(): Employee
    {
        return EmployeeController::currentEmployee() ?? throw ApiException::make('no_employee_record', 404);
    }
}
