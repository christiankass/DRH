<?php

namespace App\Modules\Core\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Portée Eloquent « institution active ». Défense en profondeur : la RLS PostgreSQL reste le
 * verrou ; cette portée rend les requêtes explicites et couvre le cas d'un contexte ouvert sur
 * plusieurs institutions.
 */
class OrganizationScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $organizationId = app(TenantContext::class)->organizationId();

        if ($organizationId === null) {
            // Aucun contexte : aucune ligne plutôt que toutes les lignes.
            $builder->whereRaw('false');

            return;
        }

        $builder->where($model->qualifyColumn('organization_id'), $organizationId);
    }
}
