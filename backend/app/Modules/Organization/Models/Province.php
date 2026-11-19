<?php

namespace App\Modules\Organization\Models;

use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Province de la RDC (référentiel national partagé, géré par l'administration nationale). */
class Province extends Model
{
    use HasTranslations, HasUuids;

    protected $fillable = ['code', 'name', 'is_active'];

    protected function casts(): array
    {
        return ['name' => I18nText::class, 'is_active' => 'boolean'];
    }
}
