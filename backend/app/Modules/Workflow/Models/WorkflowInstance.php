<?php

namespace App\Modules\Workflow\Models;

use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Exécution d'un circuit pour un objet (leave_request, mission...). */
class WorkflowInstance extends Model
{
    use BelongsToOrganization, HasUuids;

    public $timestamps = false;

    protected $table = 'workflow_instances';

    protected $fillable = ['workflow_definition_id', 'subject_type', 'subject_id', 'status', 'current_step_order', 'started_by', 'started_at', 'completed_at'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'completed_at' => 'datetime', 'current_step_order' => 'integer'];
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(WorkflowDefinition::class, 'workflow_definition_id');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(WorkflowAction::class, 'workflow_instance_id');
    }
}
