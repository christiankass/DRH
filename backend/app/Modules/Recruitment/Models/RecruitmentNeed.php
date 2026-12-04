<?php

namespace App\Modules\Recruitment\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Models\Department;
use App\Modules\Organization\Models\Position;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Besoin en personnel identifié puis validé. */
class RecruitmentNeed extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const STATUSES = ['identified', 'validated', 'rejected', 'in_recruitment', 'filled', 'cancelled'];

    public const PRIORITIES = ['low', 'medium', 'high', 'critical'];

    protected $table = 'recruitment_needs';

    protected $fillable = ['recruitment_plan_id', 'department_id', 'position_id', 'province_id', 'headcount', 'justification', 'priority', 'status', 'validated_by', 'validated_at', 'requested_by'];

    protected function casts(): array
    {
        return ['validated_at' => 'datetime', 'headcount' => 'integer'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(RecruitmentPlan::class, 'recruitment_plan_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'position_id');
    }
}
