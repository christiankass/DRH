<?php

namespace App\Modules\Core\Tenancy;

use Illuminate\Database\Eloquent\Builder;

/**
 * Référentiels mixtes (organization_id NULL = élément national commun) : on lit les éléments
 * nationaux et ceux de l'institution active ; une création sans institution explicite est
 * rattachée à l'institution active (les éléments nationaux relèvent de l'administration nationale).
 */
trait SharedWithNational
{
    public static function bootSharedWithNational(): void
    {
        static::addGlobalScope('national_or_active', function (Builder $builder) {
            $organizationId = app(TenantContext::class)->organizationId();
            $column = $builder->getModel()->qualifyColumn('organization_id');
            $builder->where(fn ($q) => $q->whereNull($column)
                ->when($organizationId, fn ($q) => $q->orWhere($column, $organizationId)));
        });

        static::creating(function ($model) {
            if (! array_key_exists('organization_id', $model->getAttributes())) {
                $model->organization_id = app(TenantContext::class)->organizationId();
            }
        });
    }

    public function isNational(): bool
    {
        return $this->organization_id === null;
    }
}
