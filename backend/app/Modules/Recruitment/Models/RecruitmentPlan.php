<?php

namespace App\Modules\Recruitment\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Plan de recrutement annuel. */
class RecruitmentPlan extends Model
{
    use BelongsToOrganization, HasTranslations, HasUuids, StoresUtcTimestamps;

    public const STATUSES = ['draft', 'submitted', 'approved', 'closed'];

    protected $table = 'recruitment_plans';

    protected $fillable = ['code', 'name', 'fiscal_year', 'status', 'approved_by', 'approved_at'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'fiscal_year' => 'integer', 'name' => I18nText::class];
    }

    public function needs(): HasMany
    {
        return $this->hasMany(RecruitmentNeed::class, 'recruitment_plan_id');
    }
}
