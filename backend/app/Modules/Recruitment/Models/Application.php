<?php

namespace App\Modules\Recruitment\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Candidature à une offre, de la réception à l'engagement. */
class Application extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const STATUSES = ['received', 'shortlisted', 'rejected', 'tested', 'interviewed', 'ranked', 'selected', 'hired', 'withdrawn'];

    protected $table = 'applications';

    protected $fillable = ['recruitment_offer_id', 'candidate_id', 'submitted_at', 'status', 'total_score', 'final_rank', 'decision_by', 'decision_at', 'hired_employee_id'];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'decision_at' => 'datetime', 'total_score' => 'float', 'final_rank' => 'integer'];
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(RecruitmentOffer::class, 'recruitment_offer_id');
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class, 'candidate_id');
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(CandidateEvaluation::class, 'application_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'hired_employee_id');
    }
}
