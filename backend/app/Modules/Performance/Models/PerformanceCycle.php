<?php

namespace App\Modules\Performance\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Campagne d'évaluation (période, échelle de notation paramétrée). */
class PerformanceCycle extends Model
{
    use BelongsToOrganization, HasTranslations, HasUuids, StoresUtcTimestamps;

    public const STATUSES = ['planned', 'objectives_setting', 'in_progress', 'review', 'closed'];

    protected $table = 'performance_cycles';

    protected $fillable = ['code', 'name', 'period_start', 'period_end', 'status', 'rating_scale'];

    protected function casts(): array
    {
        return ['period_start' => 'date:Y-m-d', 'period_end' => 'date:Y-m-d', 'rating_scale' => 'array', 'name' => I18nText::class];
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(PerformanceReview::class, 'performance_cycle_id');
    }

    public function objectives(): HasMany
    {
        return $this->hasMany(PerformanceObjective::class, 'performance_cycle_id');
    }
}
