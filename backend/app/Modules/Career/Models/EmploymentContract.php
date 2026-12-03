<?php

namespace App\Modules\Career\Models;

use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Models\JobGrade;
use App\Modules\Organization\Models\Position;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Contrat ou acte d'engagement (RG004 : historisé, jamais supprimé après validation). */
class EmploymentContract extends Model
{
    use BelongsToOrganization, HasUuids;

    public const STATUSES = ['draft', 'pending_approval', 'active', 'suspended', 'ended', 'terminated', 'cancelled'];

    protected $table = 'employment_contracts';

    protected $fillable = ['employee_id', 'contract_type_id', 'reference_number', 'start_date', 'end_date', 'probation_end_date', 'position_id', 'job_grade_id', 'weekly_hours', 'previous_contract_id', 'signed_document_id', 'status', 'termination_reason', 'approved_by', 'approved_at', 'created_by'];

    protected function casts(): array
    {
        return ['start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d', 'probation_end_date' => 'date:Y-m-d', 'weekly_hours' => 'float', 'approved_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(ContractType::class, 'contract_type_id');
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'position_id');
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(JobGrade::class, 'job_grade_id');
    }
}
