<?php

namespace App\Modules\Organization\Models;

use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Grade administratif (intitulés fournis par l'institution). */
class JobGrade extends Model
{
    use BelongsToOrganization, HasTranslations, HasUuids;

    protected $fillable = ['job_category_id', 'code', 'name', 'rank_order', 'is_active'];

    protected function casts(): array
    {
        return ['name' => I18nText::class, 'rank_order' => 'integer', 'is_active' => 'boolean'];
    }
}
