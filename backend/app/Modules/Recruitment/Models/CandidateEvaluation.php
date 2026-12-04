<?php

namespace App\Modules\Recruitment\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Présélection, test ou entretien d'un candidat. */
class CandidateEvaluation extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public $timestamps = false;

    public const TYPES = ['screening', 'written_test', 'practical_test', 'interview'];

    protected $table = 'candidate_evaluations';

    protected $fillable = ['application_id', 'evaluation_type', 'scheduled_at', 'evaluator_user_id', 'score', 'max_score', 'comment', 'evaluated_at'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'evaluated_at' => 'datetime', 'score' => 'float', 'max_score' => 'float'];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class, 'application_id');
    }
}
