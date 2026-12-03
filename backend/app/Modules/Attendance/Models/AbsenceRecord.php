<?php

namespace App\Modules\Attendance\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Models\ReferenceValue;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Absence constatée ou autorisée. */
class AbsenceRecord extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    protected $table = 'absence_records';

    protected $fillable = ['employee_id', 'absence_reason_id', 'start_at', 'end_at', 'is_justified', 'is_paid', 'supporting_document_id', 'leave_request_id', 'comment', 'recorded_by'];

    protected function casts(): array
    {
        return ['start_at' => 'datetime', 'end_at' => 'datetime', 'is_justified' => 'boolean', 'is_paid' => 'boolean'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function reason(): BelongsTo
    {
        return $this->belongsTo(ReferenceValue::class, 'absence_reason_id');
    }
}
