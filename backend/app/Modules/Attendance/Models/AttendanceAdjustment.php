<?php

namespace App\Modules\Attendance\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Correction de présence justifiée, validée par une autre personne que le demandeur (RG007). */
class AttendanceAdjustment extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public $timestamps = false;

    public const TYPES = ['add_event', 'void_event', 'change_time', 'change_type', 'excuse'];

    public const STATUSES = ['requested', 'approved', 'rejected', 'cancelled'];

    protected $table = 'attendance_adjustments';

    protected $fillable = ['employee_id', 'attendance_event_id', 'work_date', 'adjustment_type', 'corrected_occurred_at', 'corrected_event_type', 'reason', 'supporting_document_id', 'status', 'requested_by', 'requested_at', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['work_date' => 'date:Y-m-d', 'corrected_occurred_at' => 'datetime', 'requested_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(AttendanceEvent::class, 'attendance_event_id');
    }
}
