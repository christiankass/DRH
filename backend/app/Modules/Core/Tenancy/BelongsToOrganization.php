<?php

namespace App\Modules\Core\Tenancy;

use App\Modules\Organization\Models\Organization;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * À utiliser sur tout modèle dont la table porte organization_id NOT NULL.
 * - Filtre automatiquement sur l'institution active.
 * - Renseigne organization_id à la création ; refuse une création sans institution active.
 */
trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope(new OrganizationScope);

        static::creating(function ($model) {
            if (empty($model->organization_id)) {
                $organizationId = app(TenantContext::class)->organizationId()
                    ?? throw new LogicException('Aucune institution active pour créer '.static::class);
                $model->organization_id = $organizationId;
            }
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
