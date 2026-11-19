<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Attribution des rôles dans l'institution active, avec deux garde-fous (§8 et §10) :
 * - personne ne modifie ses propres droits ;
 * - personne n'attribue une permission qu'il ne détient pas lui-même (pas d'escalade),
 *   sauf l'administration nationale.
 */
class RoleAssignmentService
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly PermissionResolver $permissions,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array<string, list<mixed>> */
    public static function rules(string $prefix): array
    {
        return [
            "{$prefix}.*.role_id" => ['required', 'uuid', 'distinct'],
            "{$prefix}.*.scope_type" => ['nullable', Rule::in(['organization', 'site', 'department', 'self'])],
            "{$prefix}.*.scope_id" => ['nullable', 'uuid'],
            "{$prefix}.*.valid_from" => ['nullable', 'date'],
            "{$prefix}.*.valid_to" => ['nullable', 'date', "after_or_equal:{$prefix}.*.valid_from"],
        ];
    }

    /** @param list<array{role_id: string, scope_type?: ?string, scope_id?: ?string, valid_from?: ?string, valid_to?: ?string}> $assignments */
    public function replace(User $actor, User $user, array $assignments): void
    {
        if ($actor->id === $user->id) {
            throw ApiException::make('self_modification_forbidden', 403);
        }
        $organizationId = $this->tenant->organizationId();
        $roleIds = array_column($assignments, 'role_id');

        // Rôles visibles : modèles nationaux et rôles de l'institution (RLS).
        $roles = DB::table('roles')->whereIn('id', $roleIds)
            ->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $organizationId))
            ->pluck('id')->all();
        foreach ($assignments as $i => $a) {
            if (! in_array($a['role_id'], $roles, true)) {
                throw ApiException::make('validation_failed', 422, ["assignments.{$i}.role_id" => [__('validation.exists', ['attribute' => 'role'])]]);
            }
        }

        $this->assertNoEscalation($actor, $roleIds);
        $this->assertNoEscalation($actor, DB::table('user_role_assignments')
            ->where('organization_id', $organizationId)->where('user_id', $user->id)->pluck('role_id')->all());

        $rows = [];
        foreach ($assignments as $i => $a) {
            $scopeType = $a['scope_type'] ?? 'organization';
            $scopeId = in_array($scopeType, ['site', 'department'], true) ? ($a['scope_id'] ?? null) : null;
            if (in_array($scopeType, ['site', 'department'], true)) {
                $table = $scopeType === 'site' ? 'sites' : 'departments';
                if (! $scopeId || ! DB::table($table)->where('id', $scopeId)->where('organization_id', $organizationId)->whereNull('deleted_at')->exists()) {
                    throw ApiException::make('invalid_scope', 422, ["assignments.{$i}.scope_id" => [__('api.errors.invalid_scope')]]);
                }
            }
            $rows[] = [
                'organization_id' => $organizationId, 'user_id' => $user->id, 'role_id' => $a['role_id'],
                'scope_type' => $scopeType, 'scope_id' => $scopeId,
                'valid_from' => $a['valid_from'] ?? now()->toDateString(), 'valid_to' => $a['valid_to'] ?? null,
                'granted_by' => $actor->id,
            ];
        }

        DB::table('user_role_assignments')->where('organization_id', $organizationId)->where('user_id', $user->id)->delete();
        if ($rows !== []) {
            DB::table('user_role_assignments')->insert($rows);
        }
        $this->permissions->flush();
        $this->audit->log('roles_assigned', 'users', $user->id, sensitive: true, newValues: ['assignments' => $rows]);
    }

    /** @param list<string> $roleIds */
    public function assertNoEscalation(User $actor, array $roleIds): void
    {
        $this->assertCanGrant($actor, DB::table('role_permissions as rp')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->whereIn('rp.role_id', $roleIds)->distinct()->pluck('p.code')->all());
    }

    /** @param list<string> $codes */
    public function assertCanGrant(User $actor, array $codes): void
    {
        if ($actor->is_platform_admin) {
            return;
        }
        $missing = array_diff($codes, $this->permissions->for($actor));
        if ($missing !== []) {
            throw ApiException::make('privilege_escalation', 403, ['permissions' => array_values($missing)]);
        }
    }
}
