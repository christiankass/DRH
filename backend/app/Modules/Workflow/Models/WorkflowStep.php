<?php

namespace App\Modules\Workflow\Models;

use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Étape d'un circuit : qui valide (supérieur, chef d'unité, rôle, personne) et la nature de l'acte. */
class WorkflowStep extends Model
{
    use BelongsToOrganization, HasTranslations, HasUuids;

    public $timestamps = false;

    public const APPROVERS = ['supervisor', 'unit_head', 'role', 'user'];

    public const KINDS = ['opinion', 'control', 'decision'];

    protected $table = 'workflow_steps';

    protected $fillable = ['workflow_definition_id', 'step_order', 'name', 'approver_type', 'approver_role_id', 'approver_user_id', 'action_kind', 'sla_hours'];

    protected function casts(): array
    {
        return ['step_order' => 'integer', 'name' => I18nText::class];
    }

    public function definition(): BelongsTo
    {
        return $this->belongsTo(WorkflowDefinition::class, 'workflow_definition_id');
    }
}
