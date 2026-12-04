<?php

namespace App\Modules\Career\Models;

use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Models\Department;
use App\Modules\Organization\Models\JobGrade;
use App\Modules\Organization\Models\Position;
use App\Modules\Organization\Models\Site;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Acte de carrière : nomination, promotion, mutation... appliqué aux affectations et grades après validation (RG005). */
class CareerEvent extends Model
{
    use BelongsToOrganization, HasUuids;

    public const TYPES = ['hiring', 'nomination', 'promotion', 'step_advancement', 'grade_change', 'function_change', 'assignment', 'transfer', 'secondment', 'suspension', 'reinstatement', 'contract_renewal', 'exit', 'other'];

    public const STATUSES = ['draft', 'pending_approval', 'approved', 'rejected', 'applied', 'cancelled'];

    protected $table = 'career_events';

    protected $fillable = ['employee_id', 'event_type', 'effective_date', 'decision_reference', 'decision_date', 'decision_authority', 'decision_document_id', 'from_values', 'to_values', 'to_department_id', 'to_position_id', 'to_job_grade_id', 'to_site_id', 'comment', 'status', 'approved_by', 'approved_at', 'created_by'];

    protected function casts(): array
    {
        return ['effective_date' => 'date:Y-m-d', 'decision_date' => 'date:Y-m-d', 'from_values' => 'array', 'to_values' => 'array', 'approved_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'to_department_id');
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'to_position_id');
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(JobGrade::class, 'to_job_grade_id');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'to_site_id');
    }
}
