<?php

namespace Tests;

use App\Modules\Identity\Services\Totp;
use Database\Seeders\PermissionSeeder;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Les tests parlent à l'API avec le rôle applicatif (RLS active). Les données de test sont
 * créées avec la connexion propriétaire, puis effacées après chaque test.
 */
abstract class TestCase extends BaseTestCase
{
    protected const PASSWORD = 'Mot-de-passe-Test-2026';

    /** Secret TOTP des comptes de test créés avec la vérification en deux étapes. */
    protected const MFA_SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['login', 'password', 'api', 'mfa'] as $limiter) {
            RateLimiter::clear($limiter);
        }
        $this->app['cache']->store()->clear();
        // TRUNCATE organizations ... CASCADE vide aussi les rôles modèles nationaux : on les recrée.
        if (! $this->owner()->table('roles')->whereNull('organization_id')->exists()) {
            $this->artisan('db:seed', ['--class' => PermissionSeeder::class, '--database' => 'pgsql_owner', '--force' => true]);
        }
    }

    protected function tearDown(): void
    {
        $this->owner()->statement('TRUNCATE organizations, users, personal_access_tokens, login_history, audit_logs, user_action_tokens, provinces RESTART IDENTITY CASCADE');
        parent::tearDown();
    }

    protected function owner(): Connection
    {
        return DB::connection('pgsql_owner');
    }

    protected function createOrganization(string $code, array $name = []): string
    {
        $id = (string) Str::uuid7();
        $this->owner()->table('organizations')->insert([
            'id' => $id, 'code' => $code, 'acronym' => $code, 'organization_type' => 'institute',
            'name' => json_encode($name ?: ['fr' => "Institution {$code}", 'en' => "{$code} institution"]),
            'default_currency' => 'CDF', 'status' => 'active',
        ]);

        return $id;
    }

    /**
     * @param  array<string, list<string>>  $permissions  institution => codes de permission
     */
    protected function createUser(string $email, array $organizations = [], array $permissions = [], array $attributes = []): string
    {
        $id = (string) Str::uuid7();
        $this->owner()->table('users')->insert(array_merge([
            'id' => $id, 'email' => $email, 'display_name' => Str::before($email, '@'),
            'password_hash' => Hash::make(self::PASSWORD), 'status' => 'active', 'locale' => 'fr',
        ], $attributes));

        foreach (array_values($organizations) as $i => $organizationId) {
            $this->owner()->table('user_organizations')->insert([
                'organization_id' => $organizationId, 'user_id' => $id, 'is_default' => $i === 0,
            ]);
            if ($codes = $permissions[$organizationId] ?? []) {
                $roleId = (string) Str::uuid7();
                $this->owner()->table('roles')->insert([
                    'id' => $roleId, 'organization_id' => $organizationId, 'code' => 'test_'.Str::random(6),
                    'name' => json_encode(['fr' => 'Rôle de test', 'en' => 'Test role']),
                ]);
                foreach ($codes as $code) {
                    $this->owner()->table('role_permissions')->insert([
                        'role_id' => $roleId,
                        'permission_id' => $this->owner()->table('permissions')->where('code', $code)->value('id'),
                    ]);
                }
                $this->owner()->table('user_role_assignments')->insert([
                    'organization_id' => $organizationId, 'user_id' => $id, 'role_id' => $roleId,
                ]);
            }
        }

        return $id;
    }

    protected function createSite(string $organizationId, string $code): string
    {
        $id = (string) Str::uuid7();
        $this->owner()->table('sites')->insert([
            'id' => $id, 'organization_id' => $organizationId, 'code' => $code,
            'name' => json_encode(['fr' => "Site {$code}", 'en' => "{$code} site"]),
        ]);

        return $id;
    }

    /** Attributs d'un compte dont la vérification en deux étapes est active. */
    protected function mfaAttributes(): array
    {
        return ['mfa_enabled' => true, 'mfa_secret_encrypted' => Crypt::encryptString(self::MFA_SECRET), 'mfa_confirmed_at' => now()];
    }

    protected function totp(string $secret = self::MFA_SECRET, int $offsetSteps = 0): string
    {
        return Totp::codeAt($secret, Totp::currentStep() + $offsetSteps);
    }

    /** Connexion par l'API ; renvoie le jeton. Second facteur saisi si le compte l'exige. */
    protected function login(string $email): string
    {
        $response = $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => self::PASSWORD])->assertOk();
        if ($response->json('data.mfa_required')) {
            // Plusieurs connexions dans la même période de 30 s : on lève l'anti-rejeu.
            $this->owner()->table('users')->where('email', $email)->update(['mfa_last_used_step' => null]);
            $response = $this->postJson('/api/v1/auth/mfa/verify', [
                'challenge_token' => $response->json('data.challenge_token'), 'code' => $this->totp(),
            ])->assertOk();
        }

        return $response->json('data.token');
    }

    protected function asToken(string $token, ?string $organizationId = null, string $locale = 'fr'): static
    {
        $this->app->forgetScopedInstances();
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(array_filter([
            'Authorization' => "Bearer {$token}",
            'X-Organization-Id' => $organizationId,
            'Accept-Language' => $locale,
        ]));
    }
}
