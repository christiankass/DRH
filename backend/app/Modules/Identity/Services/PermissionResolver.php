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
 *
 * Permissions sensibles (paie, discipline, données personnelles, administration des droits) :
 * actives seulement si le compte a activé la vérification en deux étapes
 * (sigrh.auth.mfa_required_for_sensitive). Sinon elles sont « en attente » et l'interface
 * invite le titulaire à l'activer.
 */
class PermissionResolver
{
    /** @var array<string, list<string>> */
    private array $cache = [];

    public function __construct(private readonly TenantContext $tenant) {}

    /** @return list<string> Permissions effectivement utilisables. */
    public function for(User $user): array
    {
        $granted = $this->granted($user);
        if (! $this->mfaGateApplies($user)) {
            return $granted;
        }

        return array_values(array_filter($granted, fn ($p) => ! self::isSensitive($p)));
    }

    /** @return list<string> Permissions accordées par les rôles, MFA ou non. */
    public function granted(User $user): array
    {
        $organizationId = $this->tenant->organizationId();
        if ($organizationId === null) {
            return [];
        }

        return $this->cache["{$user->id}:{$organizationId}"] ??= $this->load($user, $organizationId);
    }

    /** @return list<string> Permissions sensibles en attente d'activation de la vérification en deux étapes. */
    public function pendingMfa(User $user): array
    {
        if (! $this->mfaGateApplies($user)) {
            return [];
        }

        return array_values(array_filter($this->granted($user), fn ($p) => self::isSensitive($p)));
    }

    public static function isSensitive(string $permission): bool
    {
        return (Permissions::catalog()[$permission][3] ?? false) === true;
    }

    private function mfaGateApplies(User $user): bool
    {
        return config('sigrh.auth.mfa_required_for_sensitive') && ! $user->mfa_enabled;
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
