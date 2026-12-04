<?php

namespace App\Modules\Training\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Models\Department;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Besoin en formation (individuel ou par unité). */
class TrainingNeed extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const UPDATED_AT = null;

    public const STATUSES = ['identified', 'planned', 'addressed', 'dismissed'];

    public const SOURCES = ['evaluation', 'supervisor', 'self', 'strategic_plan'];

    public const PRIORITIES = ['low', 'medium', 'high', 'critical'];

    protected $table = 'training_needs';

    protected $fillable = ['employee_id', 'department_id', 'competency_id', 'description', 'priority', 'source', 'status'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function competency(): BelongsTo
    {
        return $this->belongsTo(Competency::class, 'competency_id');
    }
}
