<?php

namespace App\Modules\Organization\Models;

use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Unité organisationnelle (direction, division, service, bureau...) de l'organigramme.
 * Historisée par valid_from / valid_to : une unité fermée reste dans l'historique.
 */
class Department extends Model
{
    use BelongsToOrganization, HasTranslations, HasUuids, SoftDeletes;

    protected $fillable = ['parent_id', 'org_unit_type_id', 'site_id', 'code', 'name', 'short_name', 'valid_from', 'valid_to'];

    protected function casts(): array
    {
        return ['name' => I18nText::class, 'valid_from' => 'date:Y-m-d', 'valid_to' => 'date:Y-m-d'];
    }

    /** Unités en vigueur à une date (par défaut aujourd'hui). */
    public function scopeActiveOn(Builder $query, ?string $date = null): void
    {
        $date ??= now()->toDateString();
        $query->whereDate('valid_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhereDate('valid_to', '>=', $date));
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(OrgUnitType::class, 'org_unit_type_id');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}
