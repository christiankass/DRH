<?php

namespace App\Modules\Attendance\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Synthèse journalière calculée : un seul statut par agent et par jour. */
class AttendanceSummary extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public $timestamps = false;

    public const STATUSES = ['present', 'late', 'absent', 'on_leave', 'on_mission', 'holiday', 'rest_day', 'incomplete', 'excused'];

    protected $table = 'attendance_summaries';

    protected $fillable = ['employee_id', 'work_date', 'shift_assignment_id', 'first_in_at', 'last_out_at', 'scheduled_minutes', 'worked_minutes', 'late_minutes', 'early_leave_minutes', 'overtime_minutes', 'day_status', 'computed_at', 'validated_by', 'validated_at', 'locked_by_payroll_period_id'];

    protected function casts(): array
    {
        return ['work_date' => 'date:Y-m-d', 'first_in_at' => 'datetime', 'last_out_at' => 'datetime', 'computed_at' => 'datetime', 'validated_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
