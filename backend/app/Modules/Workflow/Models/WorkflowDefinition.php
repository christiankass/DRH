<?php

namespace App\Modules\Workflow\Models;

use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Circuit de validation paramétrable (D-CONG-2) : étapes ordonnées, conditions d'application. */
class WorkflowDefinition extends Model
{
    use BelongsToOrganization, HasTranslations, HasUuids;

    public const SUBJECTS = ['leave_request', 'mission', 'career_event', 'attendance_adjustment', 'application'];

    protected $table = 'workflow_definitions';

    protected $fillable = ['code', 'subject_type', 'name', 'version', 'is_active', 'conditions'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'conditions' => 'array', 'version' => 'integer', 'name' => I18nText::class];
    }

    public function steps(): HasMany
    {
        return $this->hasMany(WorkflowStep::class, 'workflow_definition_id');
    }
}
