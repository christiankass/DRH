<?php

namespace App\Modules\Attendance\Models;

use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Régime horaire : modèle hebdomadaire (jour => code du poste), tolérance de retard. */
class WorkSchedule extends Model
{
    use BelongsToOrganization, HasTranslations, HasUuids;

    public const TYPES = ['standard', 'night', 'guard', 'on_call', 'rotation', 'exceptional'];

    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    protected $table = 'work_schedules';

    protected $fillable = ['code', 'name', 'schedule_type', 'weekly_pattern', 'rotation_cycle_days', 'late_tolerance_minutes', 'valid_from', 'valid_to', 'is_active'];

    protected function casts(): array
    {
        return ['weekly_pattern' => 'array', 'is_active' => 'boolean', 'valid_from' => 'date:Y-m-d', 'valid_to' => 'date:Y-m-d', 'name' => I18nText::class];
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(WorkShift::class, 'work_schedule_id');
    }
}
