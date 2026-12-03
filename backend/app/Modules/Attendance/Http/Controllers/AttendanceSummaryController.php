<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Models\AttendanceSummary;
use App\Modules\Attendance\Services\AttendanceEngine;
use App\Modules\Core\Exceptions\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Synthèses journalières (un statut par agent et par jour) : calcul par le moteur de temps,
 * consultation, validation RH et synthèse mensuelle (absentéisme, ponctualité).
 */
class AttendanceSummaryController extends Controller
{
    /** Période maximale d'un calcul à la demande. */
    private const MAX_DAYS = 62;

    public function index(Request $request): JsonResponse
    {
        $this->authorize('attendance.view');
        $request->validate([
            'employee_id' => ['nullable', 'uuid'], 'department_id' => ['nullable', 'uuid'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'],
            'day_status' => ['nullable', Rule::in(AttendanceSummary::STATUSES)], 'unvalidated' => ['nullable', 'boolean'],
        ]);
        $page = AttendanceSummary::query()->with('employee.person')
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('department_id'), fn ($q, $id) => $q->whereIn('employee_id', DB::table('employee_assignments')
                ->where('department_id', $id)->where('is_primary', true)->whereNull('end_date')->select('employee_id')))
            ->when($request->query('day_status'), fn ($q, $s) => $q->where('day_status', $s))
            ->when($request->boolean('unvalidated'), fn ($q) => $q->whereNull('validated_at'))
            ->when($request->query('from'), fn ($q, $d) => $q->where('work_date', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->where('work_date', '<=', $d))
            ->orderByDesc('work_date')->paginate(min(max((int) $request->query('per_page', 50), 1), 500));

        return response()->json([
            'data' => $page->getCollection()->map(fn ($s) => self::present($s))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $this->authorize('attendance.view');
        $summary = $this->find($id);
        $engine = app(AttendanceEngine::class);
        $date = CarbonImmutable::parse($summary->work_date->toDateString(), $engine->timezone());
        $events = DB::table('attendance_events')->where('employee_id', $summary->employee_id)
            ->whereBetween('occurred_at', [$date->subHours(4), $date->endOfDay()->addHours(12)])->orderBy('occurred_at')
            ->get(['id', 'event_type', 'capture_method', 'occurred_at', 'validation_status']);

        return response()->json(['data' => self::present($summary) + [
            'events' => $events->map(fn ($e) => (array) $e + ['occurred_at_iso' => CarbonImmutable::parse($e->occurred_at)->toIso8601String()])->values(),
        ]]);
    }

    /** Calcul (ou recalcul) des journées d'une période pour un agent, une unité ou toute l'institution. */
    public function consolidate(Request $request): JsonResponse
    {
        $this->authorize('attendance.adjust');
        $data = $request->validate([
            'from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from', 'before_or_equal:today'],
            'employee_id' => ['nullable', 'uuid', Rule::exists('employees', 'id')->where('organization_id', $this->tenant()->organizationId())],
            'department_id' => ['nullable', 'uuid', Rule::exists('departments', 'id')->where('organization_id', $this->tenant()->organizationId())],
        ]);
        if (CarbonImmutable::parse($data['from'])->diffInDays(CarbonImmutable::parse($data['to'])) >= self::MAX_DAYS) {
            throw ApiException::make('validation_failed', 422, ['to' => [__('api.errors.period_too_long', ['days' => self::MAX_DAYS])]]);
        }
        $engine = app(AttendanceEngine::class);
        $employees = $engine->employeesFor($data['department_id'] ?? null, $data['employee_id'] ?? null);
        $days = $engine->consolidate($employees, $data['from'], $data['to']);
        $this->audit()->log('consolidate', 'attendance_summaries', null, newValues: $data + ['days' => $days]);

        return response()->json(['data' => ['employees' => count($employees), 'days' => $days]]);
    }

    /** Validation RH d'une journée ou d'une sélection (ids). */
    public function validateDays(Request $request): JsonResponse
    {
        $this->authorize('attendance.adjust');
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['uuid']]);
        $count = AttendanceSummary::query()->whereIn('id', $data['ids'])->whereNull('validated_at')->whereNull('locked_by_payroll_period_id')
            ->update(['validated_by' => $this->tenant()->userId(), 'validated_at' => now()]);
        $this->audit()->log('validate', 'attendance_summaries', null, newValues: ['count' => $count]);

        return response()->json(['data' => ['validated' => $count]]);
    }

    public function validateOne(string $id): JsonResponse
    {
        $this->authorize('attendance.adjust');
        $summary = $this->find($id);
        if ($summary->locked_by_payroll_period_id) {
            throw ApiException::make('locked', 409);
        }
        $summary->update(['validated_by' => $this->tenant()->userId(), 'validated_at' => now()]);

        return response()->json(['data' => self::present($summary->fresh())]);
    }

    /** Synthèse mensuelle par agent (vue v_attendance_monthly). */
    public function monthly(Request $request): JsonResponse
    {
        $this->authorize('attendance.view');
        $data = $request->validate(['month' => ['required', 'date_format:Y-m'], 'department_id' => ['nullable', 'uuid'], 'employee_id' => ['nullable', 'uuid']]);
        $rows = DB::table('v_attendance_monthly as m')->join('v_employee_directory as d', 'd.employee_id', '=', 'm.employee_id')
            ->where('m.month', $data['month'].'-01')
            ->when($data['employee_id'] ?? null, fn ($q, $id) => $q->where('m.employee_id', $id))
            ->when($data['department_id'] ?? null, fn ($q, $id) => $q->where('d.department_id', $id))
            ->orderBy('d.last_name')->limit(1000)
            ->get(['m.*', 'd.employee_number', 'd.last_name', 'd.first_name', 'd.middle_name']);

        return response()->json(['data' => $rows->map(fn ($r) => [
            'employee' => ['id' => $r->employee_id, 'employee_number' => $r->employee_number, 'full_name' => trim(mb_strtoupper((string) $r->last_name).' '.$r->middle_name.' '.$r->first_name)],
            'days_expected' => (int) $r->days_expected, 'days_present' => (int) $r->days_present, 'days_late' => (int) $r->days_late,
            'days_absent' => (int) $r->days_absent, 'late_minutes' => (int) $r->late_minutes, 'overtime_minutes' => (int) $r->overtime_minutes,
            'absenteeism_rate' => $r->absenteeism_rate !== null ? (float) $r->absenteeism_rate : null,
            'punctuality_rate' => $r->punctuality_rate !== null ? (float) $r->punctuality_rate : null,
        ])->values()]);
    }

    private function find(string $id): AttendanceSummary
    {
        if (! Str::isUuid($id)) {
            throw ApiException::make('not_found', 404);
        }

        return AttendanceSummary::query()->findOrFail($id);
    }

    public static function present(AttendanceSummary $s): array
    {
        $s->loadMissing('employee.person');

        return [
            'id' => $s->id, 'employee' => $s->employee?->summary(), 'employee_id' => $s->employee_id, 'work_date' => $s->work_date?->toDateString(),
            'first_in_at' => AttendanceEngine::local($s->first_in_at), 'last_out_at' => AttendanceEngine::local($s->last_out_at),
            'scheduled_minutes' => $s->scheduled_minutes, 'worked_minutes' => $s->worked_minutes, 'late_minutes' => $s->late_minutes,
            'early_leave_minutes' => $s->early_leave_minutes, 'overtime_minutes' => $s->overtime_minutes, 'day_status' => $s->day_status,
            'computed_at' => $s->computed_at?->toIso8601String(), 'validated_at' => $s->validated_at?->toIso8601String(),
            'validated' => $s->validated_at !== null, 'locked' => $s->locked_by_payroll_period_id !== null,
            'status' => $s->validated_at ? 'validated' : 'to_validate', 'label' => $s->work_date?->toDateString(),
        ];
    }
}
