<?php

namespace App\Modules\Training\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\SharedWithNational;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Compétence du référentiel (nationale si organization_id est NULL). */
class Competency extends Model
{
    use HasTranslations, HasUuids, SharedWithNational, StoresUtcTimestamps;

    protected $table = 'competencies';

    protected $fillable = ['organization_id', 'code', 'name', 'domain_code', 'description'];

    protected function casts(): array
    {
        return ['name' => I18nText::class, 'description' => I18nText::class];
    }
}
