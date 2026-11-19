<?php

namespace Tests\Feature\Identity;

use App\Modules\Identity\Services\Totp;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class MfaTest extends TestCase
{
    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = $this->createOrganization('INSP');
    }

    public function test_password_alone_gives_a_challenge_not_a_token(): void
    {
        $this->createUser('paie@insp.test', [$this->org], attributes: $this->mfaAttributes());

        $res = $this->postJson('/api/v1/auth/login', ['email' => 'paie@insp.test', 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('data.mfa_required', true)
            ->assertJsonMissingPath('data.token');

        $this->postJson('/api/v1/auth/mfa/verify', ['challenge_token' => $res->json('data.challenge_token'), 'code' => $this->totp()])
            ->assertOk()
            ->assertJsonPath('data.user.email', 'paie@insp.test')
            ->assertJsonPath('data.user.mfa_enabled', true)
            ->assertJsonStructure(['data' => ['token', 'organizations']]);

        $this->assertTrue($this->owner()->table('login_history')->where('success', true)->where('mfa_used', true)->exists());
    }

    public function test_a_code_cannot_be_replayed_and_wrong_codes_lock_the_account(): void
    {
        config(['sigrh.auth.max_failed_attempts' => 3]);
        $this->createUser('paie@insp.test', [$this->org], attributes: $this->mfaAttributes());
        $challenge = fn () => $this->postJson('/api/v1/auth/login', ['email' => 'paie@insp.test', 'password' => self::PASSWORD])->json('data.challenge_token');

        $code = $this->totp();
        $this->postJson('/api/v1/auth/mfa/verify', ['challenge_token' => $challenge(), 'code' => $code])->assertOk();
        // Même code, nouvelle tentative : refusé (anti-rejeu).
        $this->postJson('/api/v1/auth/mfa/verify', ['challenge_token' => $challenge(), 'code' => $code], ['Accept-Language' => 'en'])
            ->assertStatus(422)->assertJsonPath('error.code', 'mfa_invalid_code')
            ->assertJsonPath('error.message', 'Incorrect or already used verification code.');

        $this->postJson('/api/v1/auth/mfa/verify', ['challenge_token' => $challenge(), 'code' => '000000'])->assertStatus(422);
        $this->postJson('/api/v1/auth/mfa/verify', ['challenge_token' => $challenge(), 'code' => '000000'])
            ->assertStatus(403)->assertJsonPath('error.code', 'account_locked');
    }

    public function test_tampered_or_expired_challenge_is_rejected(): void
    {
        $id = $this->createUser('paie@insp.test', [$this->org], attributes: $this->mfaAttributes());

        $this->postJson('/api/v1/auth/mfa/verify', ['challenge_token' => 'n-importe-quoi', 'code' => $this->totp()])
            ->assertStatus(401)->assertJsonPath('error.code', 'mfa_challenge_expired');

        $expired = Crypt::encryptString(json_encode(['u' => $id, 'e' => time() - 1, 'd' => 'web', 'p' => 'x']));
        $this->postJson('/api/v1/auth/mfa/verify', ['challenge_token' => $expired, 'code' => $this->totp()])
            ->assertStatus(401)->assertJsonPath('error.code', 'mfa_challenge_expired');
    }

    public function test_enrolment_confirmation_recovery_codes_and_disable(): void
    {
        $this->createUser('rh@insp.test', [$this->org]);
        $token = $this->login('rh@insp.test');

        $setup = $this->asToken($token)->postJson('/api/v1/me/mfa/setup')->assertOk();
        $secret = $setup->json('data.secret');
        $this->assertStringStartsWith('otpauth://totp/SIGRH:rh%40insp.test?secret='.$secret, $setup->json('data.otpauth_uri'));

        // Pas encore active tant que le code n'est pas confirmé.
        $this->assertFalse((bool) $this->owner()->table('users')->where('email', 'rh@insp.test')->value('mfa_enabled'));
        $this->asToken($token)->postJson('/api/v1/me/mfa/confirm', ['code' => '123456'])->assertStatus(422);

        $codes = $this->asToken($token)->postJson('/api/v1/me/mfa/confirm', ['code' => Totp::codeAt($secret, Totp::currentStep())])
            ->assertOk()->assertJsonCount(10, 'data.recovery_codes')->json('data.recovery_codes');
        $this->asToken($token)->getJson('/api/v1/me/mfa')->assertJsonPath('data.enabled', true)->assertJsonPath('data.recovery_codes_remaining', 10);

        // Connexion suivante avec un code de secours (usage unique).
        $challenge = fn () => $this->postJson('/api/v1/auth/login', ['email' => 'rh@insp.test', 'password' => self::PASSWORD])->json('data.challenge_token');
        $this->postJson('/api/v1/auth/mfa/verify', ['challenge_token' => $challenge(), 'code' => strtolower($codes[0])])->assertOk();
        $this->postJson('/api/v1/auth/mfa/verify', ['challenge_token' => $challenge(), 'code' => $codes[0]])->assertStatus(422);
        $this->asToken($token)->getJson('/api/v1/me/mfa')->assertJsonPath('data.recovery_codes_remaining', 9);

        // Désactivation : mot de passe + code exigés.
        $this->asToken($token)->postJson('/api/v1/me/mfa/disable', ['password' => 'faux', 'code' => $codes[1]])
            ->assertStatus(422)->assertJsonPath('error.code', 'invalid_password');
        $this->asToken($token)->postJson('/api/v1/me/mfa/disable', ['password' => self::PASSWORD, 'code' => $codes[1]])
            ->assertOk()->assertJsonPath('data.enabled', false);
        $this->assertNull($this->owner()->table('users')->where('email', 'rh@insp.test')->value('mfa_secret_encrypted'));
        $this->assertTrue($this->owner()->table('audit_logs')->where('action', 'security')->where('new_values->event', 'mfa_enabled')->exists());
    }

    public function test_sensitive_permissions_wait_for_mfa(): void
    {
        $this->createUser('admin@insp.test', [$this->org], [$this->org => ['users.view', 'users.manage', 'organizations.view']]);
        $token = $this->login('admin@insp.test');

        $this->asToken($token)->getJson('/api/v1/auth/me')
            ->assertJsonPath('data.permissions', ['organizations.view', 'users.view'])
            ->assertJsonPath('data.permissions_pending_mfa', ['users.manage'])
            ->assertJsonPath('data.mfa_setup_required', true);
        $this->asToken($token)->postJson('/api/v1/users', ['email' => 'x@insp.test', 'display_name' => 'X'])->assertStatus(403);

        $this->owner()->table('users')->where('email', 'admin@insp.test')->update($this->mfaAttributes());
        $this->asToken($token)->getJson('/api/v1/auth/me')
            ->assertJsonPath('data.permissions', ['organizations.view', 'users.manage', 'users.view'])
            ->assertJsonPath('data.mfa_setup_required', false);
    }
}
