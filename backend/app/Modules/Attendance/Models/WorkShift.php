<?php

namespace App\Modules\Attendance\Models;

use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Poste (vacation) d'un régime horaire. */
class WorkShift extends Model
{
    use BelongsToOrganization, HasTranslations, HasUuids;

    public $timestamps = false;

    protected $table = 'work_shifts';

    protected $fillable = ['work_schedule_id', 'code', 'name', 'start_time', 'end_time', 'crosses_midnight', 'duration_minutes', 'break_minutes', 'is_guard'];

    protected function casts(): array
    {
        return ['crosses_midnight' => 'boolean', 'is_guard' => 'boolean', 'name' => I18nText::class];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(WorkSchedule::class, 'work_schedule_id');
    }
}
