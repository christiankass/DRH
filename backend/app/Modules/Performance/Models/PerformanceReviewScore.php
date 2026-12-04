<?php

namespace App\Modules\Performance\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Training\Models\Competency;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Note d'un critère, d'un objectif ou d'une compétence. */
class PerformanceReviewScore extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public $timestamps = false;

    protected $table = 'performance_review_scores';

    protected $fillable = ['performance_review_id', 'performance_criterion_id', 'performance_objective_id', 'competency_id', 'score', 'weight', 'comment'];

    protected function casts(): array
    {
        return ['score' => 'float', 'weight' => 'float'];
    }

    public function criterion(): BelongsTo
    {
        return $this->belongsTo(PerformanceCriterion::class, 'performance_criterion_id');
    }

    public function objective(): BelongsTo
    {
        return $this->belongsTo(PerformanceObjective::class, 'performance_objective_id');
    }

    public function competency(): BelongsTo
    {
        return $this->belongsTo(Competency::class, 'competency_id');
    }
}
