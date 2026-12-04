<?php

namespace App\Modules\Training\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Programme du catalogue de formation. */
class TrainingProgram extends Model
{
    use BelongsToOrganization, HasTranslations, HasUuids, StoresUtcTimestamps;

    protected $table = 'training_programs';

    protected $fillable = ['code', 'title', 'description', 'domain_code', 'duration_hours', 'is_certifying'];

    protected function casts(): array
    {
        return ['duration_hours' => 'float', 'is_certifying' => 'boolean', 'title' => I18nText::class, 'description' => I18nText::class];
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(TrainingSession::class, 'training_program_id');
    }
}
