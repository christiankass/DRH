<?php

namespace App\Modules\Organization\Models;

use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Catégorie professionnelle (paramétrée par l'institution). */
class JobCategory extends Model
{
    use BelongsToOrganization, HasTranslations, HasUuids;

    protected $fillable = ['code', 'name', 'sort_order'];

    protected function casts(): array
    {
        return ['name' => I18nText::class, 'sort_order' => 'integer'];
    }
}
