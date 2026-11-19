<?php

namespace Database\Seeders;

use App\Modules\Identity\Permissions;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Synchronise le catalogue de permissions et les rôles modèles nationaux (idempotent). */
class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $db = DB::connection($this->command?->option('database') ?? null);

        foreach (Permissions::catalog() as $code => [$module, $fr, $en, $sensitive]) {
            $db->table('permissions')->upsert([[
                'id' => (string) Str::uuid7(),
                'code' => $code,
                'module' => $module,
                'name' => json_encode(['fr' => $fr, 'en' => $en], JSON_UNESCAPED_UNICODE),
                'is_sensitive' => $sensitive,
            ]], ['code'], ['module', 'name', 'is_sensitive']);
        }
        $permissionIds = $db->table('permissions')->pluck('id', 'code');

        foreach (Permissions::systemRoles() as $code => $role) {
            $existing = $db->table('roles')->whereNull('organization_id')->where('code', $code)->value('id');
            $name = json_encode(['fr' => $role['fr'], 'en' => $role['en']], JSON_UNESCAPED_UNICODE);
            if ($existing) {
                $db->table('roles')->where('id', $existing)->update(['name' => $name, 'updated_at' => now()]);
                $roleId = $existing;
            } else {
                $roleId = (string) Str::uuid7();
                $db->table('roles')->insert([
                    'id' => $roleId, 'organization_id' => null, 'code' => $code, 'name' => $name,
                    'scope_level' => 'organization', 'is_system' => true,
                ]);
            }
            // Rôle système : ses permissions suivent le catalogue.
            $db->table('role_permissions')->where('role_id', $roleId)->delete();
            $db->table('role_permissions')->insert(array_map(
                fn ($p) => ['role_id' => $roleId, 'permission_id' => $permissionIds[$p]],
                $role['permissions']
            ));
        }
    }
}
