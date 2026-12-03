<?php

namespace App\Modules\Attendance\Models;

use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\SharedWithNational;
use App\Modules\Organization\Models\Province;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Jour férié national (organization_id NULL) ou propre à l'institution. */
class PublicHoliday extends Model
{
    use HasTranslations, HasUuids, SharedWithNational;

    protected $table = 'public_holidays';

    protected $fillable = ['province_id', 'holiday_date', 'name'];

    protected function casts(): array
    {
        return ['holiday_date' => 'date:Y-m-d', 'name' => I18nText::class];
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class, 'province_id');
    }
}
