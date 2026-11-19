<?php

namespace App\Modules\Identity\Models;

use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Permission élémentaire (catalogue défini par Permissions::catalog()). */
class Permission extends Model
{
    use HasTranslations, HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['code', 'module', 'name', 'is_sensitive'];

    protected function casts(): array
    {
        return ['name' => I18nText::class, 'is_sensitive' => 'boolean'];
    }
}
