<?php

namespace App\Modules\Identity\Models;

use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Rôle configurable. organization_id NULL : modèle national réutilisable par toutes les
 * institutions (lisible par tous, modifiable par l'administration nationale, RLS).
 */
class Role extends Model
{
    use HasTranslations, HasUuids;

    protected $fillable = ['organization_id', 'code', 'name', 'scope_level', 'is_system'];

    protected function casts(): array
    {
        return ['name' => I18nText::class, 'is_system' => 'boolean'];
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions');
    }
}
