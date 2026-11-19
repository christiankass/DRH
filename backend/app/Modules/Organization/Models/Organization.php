<?php

namespace App\Modules\Organization\Models;

use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Institution hébergée (INSP, COUSP...). Racine de l'isolation : la RLS ne laisse voir que
 * les institutions du contexte (ou toutes pour l'administration nationale).
 */
class Organization extends Model
{
    use HasTranslations, HasUuids;

    protected $fillable = [
        'parent_organization_id', 'code', 'acronym', 'name', 'organization_type',
        'head_office_province_id', 'default_locale', 'default_currency', 'timezone', 'status',
    ];

    protected function casts(): array
    {
        return ['name' => I18nText::class];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_organization_id');
    }

    public function sites(): HasMany
    {
        return $this->hasMany(Site::class);
    }
}
