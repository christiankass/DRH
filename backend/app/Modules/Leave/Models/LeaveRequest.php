<?php

namespace App\Modules\Leave\Models;

use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Demande de congé ou de permission, validée par le circuit de l'institution. */
class LeaveRequest extends Model
{
    use BelongsToOrganization, HasUuids;

    public const STATUSES = ['draft', 'submitted', 'in_review', 'approved', 'rejected', 'cancelled', 'interrupted'];

    protected $table = 'leave_requests';

    protected $fillable = ['employee_id', 'leave_type_id', 'reference_number', 'start_date', 'end_date', 'start_half_day', 'end_half_day', 'days_requested', 'reason', 'interim_employee_id', 'supporting_document_id', 'decision_document_id', 'status', 'submitted_at', 'decided_at', 'decided_by', 'actual_return_date', 'created_by'];

    protected function casts(): array
    {
        return ['start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d', 'actual_return_date' => 'date:Y-m-d', 'start_half_day' => 'boolean', 'end_half_day' => 'boolean', 'days_requested' => 'float', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    public function interim(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'interim_employee_id');
    }
}
