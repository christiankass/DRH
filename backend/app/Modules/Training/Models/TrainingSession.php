<?php

namespace App\Modules\Training\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Models\Site;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Session planifiée d'un programme. */
class TrainingSession extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const STATUSES = ['planned', 'open', 'in_progress', 'completed', 'cancelled'];

    public const MODES = ['onsite', 'online', 'hybrid'];

    protected $table = 'training_sessions';

    protected $fillable = ['training_program_id', 'code', 'start_date', 'end_date', 'location', 'site_id', 'delivery_mode', 'provider_name', 'trainer_names', 'trainer_employee_id', 'capacity', 'language', 'cost_amount', 'cost_currency', 'funding_source', 'status'];

    protected function casts(): array
    {
        return ['start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d', 'capacity' => 'integer', 'cost_amount' => 'float'];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(TrainingProgram::class, 'training_program_id');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(EmployeeTraining::class, 'training_session_id');
    }
}
