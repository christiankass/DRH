<?php

namespace App\Modules\Recruitment\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Models\Position;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Offre d'emploi (texte bilingue). */
class RecruitmentOffer extends Model
{
    use BelongsToOrganization, HasTranslations, HasUuids, StoresUtcTimestamps;

    public const STATUSES = ['draft', 'published', 'closed', 'selection', 'completed', 'cancelled'];

    protected $table = 'recruitment_offers';

    protected $fillable = ['recruitment_need_id', 'position_id', 'reference_number', 'title', 'description', 'requirements', 'contract_type_id', 'site_id', 'openings', 'published_at', 'closes_at', 'status', 'created_by'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'closes_at' => 'datetime', 'openings' => 'integer', 'title' => I18nText::class, 'description' => I18nText::class, 'requirements' => I18nText::class];
    }

    public function need(): BelongsTo
    {
        return $this->belongsTo(RecruitmentNeed::class, 'recruitment_need_id');
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'position_id');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class, 'recruitment_offer_id');
    }
}
