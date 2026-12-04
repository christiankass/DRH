<?php

namespace App\Modules\Attendance\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Models\ReferenceValue;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Heures supplémentaires et de garde à valider avant la paie. */
class OvertimeRecord extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const UPDATED_AT = null;

    public const STATUSES = ['pending', 'approved', 'rejected', 'paid'];

    protected $table = 'overtime_records';

    protected $fillable = ['employee_id', 'work_date', 'minutes', 'overtime_type_id', 'source', 'status', 'approved_by', 'approved_at', 'payroll_period_id'];

    protected function casts(): array
    {
        return ['work_date' => 'date:Y-m-d', 'approved_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(ReferenceValue::class, 'overtime_type_id');
    }
}
