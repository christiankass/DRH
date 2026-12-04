<?php

namespace App\Modules\Performance\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Évaluation d'un agent (auto-évaluation, supérieur, calibrage). */
class PerformanceReview extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const TYPES = ['self', 'supervisor', 'calibration'];

    public const STATUSES = ['draft', 'submitted', 'acknowledged', 'contested', 'final'];

    protected $table = 'performance_reviews';

    protected $fillable = ['performance_cycle_id', 'employee_id', 'reviewer_employee_id', 'review_type', 'overall_score', 'overall_rating_code', 'strengths', 'improvement_areas', 'comments', 'employee_comment', 'status', 'submitted_at', 'acknowledged_at'];

    protected function casts(): array
    {
        return ['overall_score' => 'float', 'submitted_at' => 'datetime', 'acknowledged_at' => 'datetime'];
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(PerformanceCycle::class, 'performance_cycle_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'reviewer_employee_id');
    }

    public function scores(): HasMany
    {
        return $this->hasMany(PerformanceReviewScore::class, 'performance_review_id');
    }
}
