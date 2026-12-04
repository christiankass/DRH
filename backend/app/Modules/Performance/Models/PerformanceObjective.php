<?php

namespace App\Modules\Performance\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Models\Department;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Objectif individuel ou d'unité pour une campagne. */
class PerformanceObjective extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const STATUSES = ['draft', 'agreed', 'in_progress', 'achieved', 'partially_achieved', 'not_achieved', 'cancelled'];

    protected $table = 'performance_objectives';

    protected $fillable = ['performance_cycle_id', 'employee_id', 'department_id', 'title', 'description', 'indicator', 'target_value', 'achieved_value', 'weight', 'achievement_rate', 'status'];

    protected function casts(): array
    {
        return ['weight' => 'float', 'achievement_rate' => 'float'];
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(PerformanceCycle::class, 'performance_cycle_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }
}
