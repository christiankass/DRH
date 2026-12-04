<?php

namespace App\Modules\Attendance\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Models\Site;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Planning nominatif (garde, permanence, mobilisation). */
class ShiftAssignment extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const TYPES = ['planned', 'on_call', 'mobilization', 'replacement'];

    public const STATUSES = ['planned', 'confirmed', 'completed', 'cancelled'];

    protected $table = 'shift_assignments';

    protected $fillable = ['employee_id', 'work_shift_id', 'site_id', 'team_id', 'work_date', 'starts_at', 'ends_at', 'assignment_type', 'status', 'created_by'];

    protected function casts(): array
    {
        return ['work_date' => 'date:Y-m-d', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(WorkShift::class, 'work_shift_id');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team_id');
    }
}
