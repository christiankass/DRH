<?php

namespace App\Modules\Workflow\Models;

use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Avis ou décision d'une étape (journal en ajout seul). */
class WorkflowAction extends Model
{
    use BelongsToOrganization, HasUuids;

    public $timestamps = false;

    protected $table = 'workflow_actions';

    protected $fillable = ['workflow_instance_id', 'step_order', 'actor_user_id', 'on_behalf_of_user_id', 'action', 'comment', 'acted_at'];

    protected function casts(): array
    {
        return ['acted_at' => 'datetime', 'step_order' => 'integer'];
    }
}
