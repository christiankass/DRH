<?php

namespace App\Modules\Performance\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Critère d'évaluation de l'institution. */
class PerformanceCriterion extends Model
{
    use BelongsToOrganization, HasTranslations, HasUuids, StoresUtcTimestamps;

    public $timestamps = false;

    protected $table = 'performance_criteria';

    protected $fillable = ['code', 'name', 'description', 'default_weight', 'is_active'];

    protected function casts(): array
    {
        return ['default_weight' => 'float', 'is_active' => 'boolean', 'name' => I18nText::class, 'description' => I18nText::class];
    }
}
