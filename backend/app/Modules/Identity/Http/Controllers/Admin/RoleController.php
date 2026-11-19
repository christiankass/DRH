<?php

namespace App\Modules\Identity\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\I18nRules;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Permissions;
use App\Modules\Identity\Services\PermissionResolver;
use App\Modules\Identity\Services\RoleAssignmentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Rôles (§10) : les modèles nationaux (organization_id NULL) sont en lecture seule pour les
 * institutions, qui créent leurs propres rôles, éventuellement par copie d'un modèle.
 */
class RoleController extends Controller
{
    public function index(): JsonResponse
    {
        $this->authorizeView();
        $roles = Role::query()
            ->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $this->tenant()->organizationId()))
            ->with('permissions:id,code')
            ->orderByRaw('organization_id is null')->orderBy('code')
            ->get();
        $counts = DB::table('user_role_assignments')->where('organization_id', $this->tenant()->organizationId())
            ->groupBy('role_id')->selectRaw('role_id, count(*) as n')->pluck('n', 'role_id');

        return response()->json(['data' => $roles->map(fn (Role $r) => $this->present($r, (int) ($counts[$r->id] ?? 0)))]);
    }

    public function show(string $id): JsonResponse
    {
        $this->authorizeView();
        $role = $this->find($id);

        return response()->json(['data' => $this->present($role, $this->assignmentCount($role))]);
    }

    public function store(Request $request, RoleAssignmentService $guard): JsonResponse
    {
        $this->authorize('roles.manage');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_.-]+$/'],
            ...I18nRules::for('name'),
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in(array_keys(Permissions::catalog()))],
            'copy_from' => ['nullable', 'uuid'],
        ]);

        $codes = $data['permissions'] ?? [];
        if (! empty($data['copy_from']) && ! array_key_exists('permissions', $data)) {
            $codes = $this->find($data['copy_from'])->permissions->pluck('code')->all();
        }
        $guard->assertCanGrant($request->user(), $codes);
        $taken = DB::table('roles')->where('code', $data['code'])
            ->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $this->tenant()->organizationId()))->exists();
        if ($taken) {
            throw ApiException::make('duplicate_code', 409, ['code' => [__('api.errors.duplicate_code')]]);
        }

        $role = DB::transaction(function () use ($data, $codes) {
            $role = Role::create([
                'organization_id' => $this->tenant()->organizationId(),
                'code' => $data['code'],
                'name' => I18nRules::clean($data['name']),
                'scope_level' => 'organization',
                'is_system' => false,
            ]);
            $this->syncPermissions($role, $codes);

            return $role;
        });
        $this->audit()->log('role_created', 'roles', $role->id, sensitive: true, newValues: ['permissions' => $codes]);

        return response()->json(['data' => $this->present($role->fresh('permissions'), 0)], 201);
    }

    public function update(Request $request, string $id, RoleAssignmentService $guard, PermissionResolver $resolver): JsonResponse
    {
        $this->authorize('roles.manage');
        $role = $this->editable($id);
        $data = $request->validate([
            ...I18nRules::for('name', sometimes: true),
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', Rule::in(array_keys(Permissions::catalog()))],
        ]);

        DB::transaction(function () use ($role, $data, $guard, $request) {
            if (isset($data['name'])) {
                $role->name = I18nRules::clean($data['name']);
                $role->save();
            }
            if (array_key_exists('permissions', $data)) {
                $current = $role->permissions->pluck('code')->all();
                // Ajouter OU retirer une permission qu'on ne détient pas est refusé.
                $guard->assertCanGrant($request->user(), array_values(array_merge(
                    array_diff($data['permissions'], $current), array_diff($current, $data['permissions'])
                )));
                $this->syncPermissions($role, $data['permissions']);
            }
        });
        $resolver->flush();
        $this->audit()->log('role_updated', 'roles', $role->id, sensitive: true, newValues: $data);

        return $this->show($role->id);
    }

    public function destroy(string $id): Response
    {
        $this->authorize('roles.manage');
        $role = $this->editable($id);
        if ($this->assignmentCount($role) > 0) {
            throw ApiException::make('role_in_use', 409);
        }
        $role->delete();
        $this->audit()->log('role_deleted', 'roles', $role->id, sensitive: true);

        return response()->noContent();
    }

    /** Catalogue des permissions, groupé par module du cahier des charges. */
    public function permissions(): JsonResponse
    {
        $this->authorizeView();
        $locale = app()->getLocale();
        $items = collect(Permissions::catalog())->map(fn ($p, $code) => [
            'code' => $code, 'module' => $p[0], 'name' => ['fr' => $p[1], 'en' => $p[2]],
            'name_display' => $locale === 'en' ? $p[2] : $p[1], 'is_sensitive' => $p[3],
        ])->values();

        return response()->json(['data' => $items]);
    }

    private function authorizeView(): void
    {
        if (! Gate::any(['users.view', 'roles.manage'])) {
            throw new AuthorizationException;
        }
    }

    private function find(string $id): Role
    {
        if (! Str::isUuid($id)) {
            throw ApiException::make('not_found', 404);
        }

        return Role::query()->with('permissions:id,code')
            ->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $this->tenant()->organizationId()))
            ->findOrFail($id);
    }

    private function editable(string $id): Role
    {
        $role = $this->find($id);
        if ($role->organization_id === null) {
            throw ApiException::make('system_role_readonly', 403);
        }

        return $role;
    }

    /** @param list<string> $codes */
    private function syncPermissions(Role $role, array $codes): void
    {
        $ids = DB::table('permissions')->whereIn('code', array_unique($codes))->pluck('id')->all();
        $role->permissions()->sync($ids);
    }

    private function assignmentCount(Role $role): int
    {
        return DB::table('user_role_assignments')->where('organization_id', $this->tenant()->organizationId())->where('role_id', $role->id)->count();
    }

    private function present(Role $role, int $assignments): array
    {
        $codes = $role->permissions->pluck('code')->sort()->values()->all();

        return [
            'id' => $role->id,
            'code' => $role->code,
            'name' => $role->name,
            'name_display' => I18nText::resolve($role->name),
            'is_template' => $role->organization_id === null,
            'is_system' => $role->is_system,
            'permissions' => $codes,
            'sensitive_permissions' => array_values(array_filter($codes, [PermissionResolver::class, 'isSensitive'])),
            'assignments_count' => $assignments,
        ];
    }
}
