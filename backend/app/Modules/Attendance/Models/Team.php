<?php

namespace App\Modules\Attendance\Models;

use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Models\Department;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Équipe opérationnelle : rotation, cellule d'urgence, intervention rapide. */
class Team extends Model
{
    use BelongsToOrganization, HasTranslations, HasUuids;

    public const TYPES = ['rotation_team', 'emergency_cell', 'rapid_response', 'project', 'other'];

    protected $table = 'teams';

    protected $fillable = ['department_id', 'code', 'name', 'team_type', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'name' => I18nText::class];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(TeamMember::class, 'team_id');
    }
}
