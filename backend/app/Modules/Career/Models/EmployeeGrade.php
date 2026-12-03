<?php

namespace App\Modules\Career\Models;

use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Models\JobGrade;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Historique du grade et de l'échelon. */
class EmployeeGrade extends Model
{
    use BelongsToOrganization, HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'employee_grades';

    protected $fillable = ['employee_id', 'job_grade_id', 'step', 'start_date', 'end_date', 'career_event_id'];

    protected function casts(): array
    {
        return ['start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d', 'step' => 'integer'];
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(JobGrade::class, 'job_grade_id');
    }
}
