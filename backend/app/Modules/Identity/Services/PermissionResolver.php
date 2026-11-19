<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Identity\Permissions;
use Illuminate\Support\Facades\DB;

/**
 * Permissions effectives d'un compte dans l'institution active : union des permissions de ses
 * rôles en cours de validité. Mise en cache pour la durée de la requête.
 * Les périmètres (site, unité, soi-même) sont appliqués par les policies de chaque module.
 */
class PermissionResolver
{
    /** @var array<string, list<string>> */
    private array $cache = [];

    public function __construct(private readonly TenantContext $tenant) {}

    /** @return list<string> */
    public function for(User $user): array
    {
        $organizationId = $this->tenant->organizationId();
        if ($organizationId === null) {
            return [];
        }

        return $this->cache["{$user->id}:{$organizationId}"] ??= $this->load($user, $organizationId);
    }

    /** @return list<string> */
    private function load(User $user, string $organizationId): array
    {
        $granted = DB::table('user_role_assignments as ura')
            ->join('roles as r', 'r.id', '=', 'ura.role_id')
            ->join('role_permissions as rp', 'rp.role_id', '=', 'r.id')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('ura.user_id', $user->id)
            ->where('ura.organization_id', $organizationId)
            ->whereDate('ura.valid_from', '<=', now()->toDateString())
            ->where(fn ($q) => $q->whereNull('ura.valid_to')->orWhereDate('ura.valid_to', '>=', now()->toDateString()))
            ->distinct()
            ->orderBy('p.code')
            ->pluck('p.code')
            ->all();

        // Administrateur national (§10) : consulter, créer et modifier partout ; les validations
        // restent soumises à une habilitation explicite (rôle attribué).
        if ($user->is_platform_admin) {
            $granted = array_merge($granted, array_filter(
                array_keys(Permissions::catalog()),
                fn ($p) => ! str_ends_with($p, '.approve') && $p !== 'payroll.close'
            ));
        }

        $granted = array_values(array_unique($granted));
        sort($granted);

        return $granted;
    }

    public function has(User $user, string $permission): bool
    {
        return in_array($permission, $this->for($user), true);
    }

    public function flush(): void
    {
        $this->cache = [];
    }
}
