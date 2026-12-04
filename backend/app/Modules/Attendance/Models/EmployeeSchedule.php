<?php

namespace App\Modules\Attendance\Models;

use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Régime horaire de référence d'un agent sur une période. */
class EmployeeSchedule extends Model
{
    use BelongsToOrganization, HasUuids;

    public $timestamps = false;

    protected $table = 'employee_schedules';

    protected $fillable = ['employee_id', 'work_schedule_id', 'start_date', 'end_date'];

    protected function casts(): array
    {
        return ['start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(WorkSchedule::class, 'work_schedule_id');
    }
}
