<?php

namespace App\Modules\Attendance\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Models\Site;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pointage brut, immuable (RG006) : les corrections passent par AttendanceAdjustment. */
class AttendanceEvent extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public $timestamps = false;

    public const TYPES = ['check_in', 'check_out', 'break_start', 'break_end', 'authorized_exit', 'return', 'other'];

    public const METHODS = ['fingerprint', 'face', 'rfid', 'nfc', 'pin', 'web', 'manual', 'import'];

    public const VALIDATION = ['pending', 'valid', 'duplicate', 'unmatched', 'rejected'];

    protected $table = 'attendance_events';

    protected $fillable = ['id', 'site_id', 'edge_node_id', 'attendance_device_id', 'sync_batch_id', 'employee_id', 'external_user_ref', 'event_type', 'capture_method', 'occurred_at', 'received_at', 'device_sequence_number', 'entered_by', 'justification', 'import_reference', 'payload', 'validation_status', 'processed_at'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'received_at' => 'datetime', 'processed_at' => 'datetime', 'payload' => 'array'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(AttendanceDevice::class, 'attendance_device_id');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }
}
