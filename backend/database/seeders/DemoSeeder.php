<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Données de démonstration pour le développement local UNIQUEMENT (APP_ENV=local).
 * Deux institutions fictives et trois comptes ; mot de passe : DEMO_PASSWORD (.env).
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $db = DB::connection($this->command?->option('database') ?? null);
        $password = Hash::make(env('DEMO_PASSWORD') ?: 'Sigrh-Demo-2026!');

        $orgs = [
            'INSP' => ['id' => '0193a000-0000-7000-8000-00000000000a', 'type' => 'institute',
                'fr' => 'Institut National de Santé Publique', 'en' => 'National Institute of Public Health'],
            'COUSP' => ['id' => '0193a000-0000-7000-8000-00000000000b', 'type' => 'emergency_center',
                'fr' => 'Centre des Opérations d\'Urgence de Santé Publique', 'en' => 'Public Health Emergency Operations Centre'],
        ];
        $kinshasa = $db->table('provinces')->where('code', 'CD-KN')->value('id');
        foreach ($orgs as $code => $o) {
            $db->table('organizations')->upsert([[
                'id' => $o['id'], 'code' => $code, 'acronym' => $code, 'organization_type' => $o['type'],
                'name' => json_encode(['fr' => $o['fr'], 'en' => $o['en']], JSON_UNESCAPED_UNICODE),
                'default_currency' => 'CDF', 'status' => 'active',
            ]], ['id'], ['name']);
            $db->table('sites')->upsert([[
                'organization_id' => $o['id'], 'code' => 'KIN', 'site_type' => 'head_office', 'city' => 'Kinshasa', 'province_id' => $kinshasa,
                'name' => json_encode(['fr' => 'Siège, Kinshasa', 'en' => 'Head office, Kinshasa'], JSON_UNESCAPED_UNICODE),
            ]], ['organization_id', 'code'], ['name', 'province_id']);
        }

        $users = [
            ['id' => '0193a000-0000-7000-8000-0000000000a1', 'email' => 'admin@sigrh.test', 'display_name' => 'Administrateur national', 'admin' => true, 'orgs' => [], 'role' => null],
            ['id' => '0193a000-0000-7000-8000-0000000000a2', 'email' => 'drh@insp.test', 'display_name' => 'Directeur RH INSP', 'admin' => false, 'orgs' => ['INSP', 'COUSP'], 'role' => 'hr_director'],
            ['id' => '0193a000-0000-7000-8000-0000000000a3', 'email' => 'agent@cousp.test', 'display_name' => 'Agent COUSP', 'admin' => false, 'orgs' => ['COUSP'], 'role' => 'employee'],
        ];
        foreach ($users as $u) {
            $db->table('users')->upsert([[
                'id' => $u['id'], 'email' => $u['email'], 'display_name' => $u['display_name'],
                'password_hash' => $password, 'is_platform_admin' => $u['admin'], 'status' => 'active', 'locale' => 'fr', 'failed_login_count' => 0,
            ]], ['id'], ['password_hash', 'status', 'failed_login_count']);
            foreach ($u['orgs'] as $i => $code) {
                $orgId = $orgs[$code]['id'];
                $db->table('user_organizations')->upsert([[
                    'organization_id' => $orgId, 'user_id' => $u['id'], 'is_default' => $i === 0,
                ]], ['organization_id', 'user_id'], ['is_default']);
                $roleId = $db->table('roles')->whereNull('organization_id')->where('code', $u['role'])->value('id');
                $exists = $db->table('user_role_assignments')->where(['organization_id' => $orgId, 'user_id' => $u['id'], 'role_id' => $roleId])->exists();
                if (! $exists) {
                    $db->table('user_role_assignments')->insert(['organization_id' => $orgId, 'user_id' => $u['id'], 'role_id' => $roleId]);
                }
            }
        }
    }
}
