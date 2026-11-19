<?php

namespace App\Modules\Core\Tenancy;

use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;

/**
 * Contexte d'institution de la requête ou du job en cours.
 *
 * Il est poussé dans la session PostgreSQL (app.user_id, app.organization_ids,
 * app.platform_admin), lue par les politiques RLS du schéma (11_rls_droits.sql).
 * Portée « session » (set_config(..., false)) : la valeur vaut pour toutes les requêtes de
 * la connexion, dans ou hors transaction. reset() est appelé en fin de requête et de job ;
 * il est indispensable avec Octane ou un pool de connexions en mode session.
 */
final class TenantContext
{
    private ?string $userId = null;

    /** @var list<string> */
    private array $organizationIds = [];

    private ?string $activeOrganizationId = null;

    private bool $platformAdmin = false;

    public function __construct(private readonly DatabaseManager $db) {}

    public function userId(): ?string
    {
        return $this->userId;
    }

    public function organizationId(): ?string
    {
        return $this->activeOrganizationId;
    }

    /** @return list<string> */
    public function organizationIds(): array
    {
        return $this->organizationIds;
    }

    public function isPlatformAdmin(): bool
    {
        return $this->platformAdmin;
    }

    public function hasOrganization(): bool
    {
        return $this->activeOrganizationId !== null;
    }

    public function setUser(?string $userId): void
    {
        $this->userId = $userId;
        $this->apply();
    }

    /** Institution active (et, par défaut, seule institution visible par la RLS). */
    public function setOrganization(?string $organizationId): void
    {
        $this->activeOrganizationId = $organizationId;
        $this->organizationIds = $organizationId ? [$organizationId] : [];
        $this->apply();
    }

    public function setPlatformAdmin(bool $on): void
    {
        $this->platformAdmin = $on;
        $this->apply();
    }

    /** Exécute $callback avec l'administration nationale activée, puis restaure l'état. */
    public function asPlatformAdmin(Closure $callback): mixed
    {
        $previous = $this->platformAdmin;
        $this->setPlatformAdmin(true);
        try {
            return $callback();
        } finally {
            $this->setPlatformAdmin($previous);
        }
    }

    /** Exécute $callback dans une autre institution (jobs, commandes), puis restaure l'état. */
    public function runAs(?string $userId, string $organizationId, Closure $callback): mixed
    {
        $saved = [$this->userId, $this->activeOrganizationId, $this->organizationIds, $this->platformAdmin];
        $this->userId = $userId;
        $this->activeOrganizationId = $organizationId;
        $this->organizationIds = [$organizationId];
        $this->platformAdmin = false;
        $this->apply();
        try {
            return $callback();
        } finally {
            [$this->userId, $this->activeOrganizationId, $this->organizationIds, $this->platformAdmin] = $saved;
            $this->apply();
        }
    }

    public function reset(): void
    {
        $this->userId = null;
        $this->activeOrganizationId = null;
        $this->organizationIds = [];
        $this->platformAdmin = false;
        $this->apply();
    }

    /** Pousse le contexte dans la session PostgreSQL de la connexion par défaut. */
    public function apply(?ConnectionInterface $connection = null): void
    {
        $connection ??= $this->db->connection();
        if ($connection->getDriverName() !== 'pgsql') {
            return;
        }
        $connection->selectOne(
            "select set_config('app.user_id', ?, false),
                    set_config('app.organization_ids', ?, false),
                    set_config('app.platform_admin', ?, false)",
            [
                $this->userId ?? '',
                $this->organizationIds === [] ? '' : '{'.implode(',', $this->organizationIds).'}',
                $this->platformAdmin ? 'on' : 'off',
            ]
        );
    }
}
