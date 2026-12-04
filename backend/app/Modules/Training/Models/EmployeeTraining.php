<?php

namespace App\Modules\Training\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Participation d'un agent à une session, ou formation externe déclarée. */
class EmployeeTraining extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const STATUSES = ['nominated', 'registered', 'attended', 'completed', 'failed', 'absent', 'cancelled'];

    protected $table = 'employee_trainings';

    protected $fillable = ['employee_id', 'training_session_id', 'external_title', 'external_provider', 'start_date', 'end_date', 'status', 'score', 'evaluation_rating', 'evaluation_comment', 'certificate_document_id'];

    protected function casts(): array
    {
        return ['start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d', 'score' => 'float', 'evaluation_rating' => 'integer'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(TrainingSession::class, 'training_session_id');
    }
}
