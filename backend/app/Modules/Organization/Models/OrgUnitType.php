<?php

namespace App\Modules\Organization\Models;

use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Niveau de structure (direction, division, service...) propre à l'institution. */
class OrgUnitType extends Model
{
    use BelongsToOrganization, HasTranslations, HasUuids;

    protected $fillable = ['code', 'name', 'hierarchy_level'];

    protected function casts(): array
    {
        return ['name' => I18nText::class, 'hierarchy_level' => 'integer'];
    }
}
