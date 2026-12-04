<?php

namespace App\Modules\Attendance\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Correspondance identifiant du terminal <-> agent. */
class DeviceEnrollment extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public $timestamps = false;

    protected $table = 'employee_device_enrollments';

    protected $fillable = ['employee_id', 'attendance_device_id', 'external_user_ref', 'enrolled_at', 'revoked_at'];

    protected function casts(): array
    {
        return ['enrolled_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(AttendanceDevice::class, 'attendance_device_id');
    }
}
