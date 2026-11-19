<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('login');
    }

    public function test_health_is_public(): void
    {
        $this->getJson('/api/v1/health')->assertOk()->assertJson(['status' => 'ok', 'database' => 'ok']);
    }

    public function test_login_returns_token_user_and_institutions(): void
    {
        $insp = $this->createOrganization('INSP');
        $this->createUser('rh@insp.test', [$insp]);

        $this->postJson('/api/v1/auth/login', ['email' => 'RH@insp.test', 'password' => self::PASSWORD], ['Accept-Language' => 'fr'])
            ->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.email', 'rh@insp.test')
            ->assertJsonPath('data.organizations.0.id', $insp)
            ->assertJsonPath('data.organizations.0.name_display', 'Institution INSP')
            ->assertJsonStructure(['data' => ['token', 'expires_at']]);

        $this->assertTrue($this->owner()->table('login_history')->where('success', true)->exists());
        $this->assertTrue($this->owner()->table('audit_logs')->where('action', 'login')->exists());
    }

    public function test_wrong_password_and_unknown_account_give_the_same_translated_error(): void
    {
        $this->createUser('rh@insp.test', [$this->createOrganization('INSP')]);

        $wrong = $this->postJson('/api/v1/auth/login', ['email' => 'rh@insp.test', 'password' => 'faux'], ['Accept-Language' => 'fr'])
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'invalid_credentials')
            ->assertJsonPath('error.message', 'Adresse e-mail ou mot de passe incorrect.');
        $this->assertNotEmpty($wrong->json('error.request_id'));

        $this->postJson('/api/v1/auth/login', ['email' => 'inconnu@insp.test', 'password' => 'faux'], ['Accept-Language' => 'en'])
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'invalid_credentials')
            ->assertJsonPath('error.message', 'Incorrect email address or password.');

        $this->assertSame(2, $this->owner()->table('login_history')->where('success', false)->count());
    }

    public function test_account_is_locked_after_too_many_failures(): void
    {
        config(['sigrh.auth.max_failed_attempts' => 3]);
        $this->createUser('rh@insp.test', [$this->createOrganization('INSP')]);

        foreach ([401, 401] as $status) {
            $this->postJson('/api/v1/auth/login', ['email' => 'rh@insp.test', 'password' => 'faux'])->assertStatus($status);
        }
        $this->postJson('/api/v1/auth/login', ['email' => 'rh@insp.test', 'password' => 'faux'])
            ->assertStatus(403)->assertJsonPath('error.code', 'account_locked');
        // Même le bon mot de passe est refusé ensuite.
        $this->postJson('/api/v1/auth/login', ['email' => 'rh@insp.test', 'password' => self::PASSWORD])
            ->assertStatus(403)->assertJsonPath('error.code', 'account_locked');

        $this->assertSame('locked', $this->owner()->table('users')->where('email', 'rh@insp.test')->value('status'));
    }

    public function test_mfa_accounts_do_not_receive_a_token_yet(): void
    {
        $this->createUser('paie@insp.test', [$this->createOrganization('INSP')], attributes: [
            'mfa_enabled' => true, 'mfa_secret_encrypted' => 'x',
        ]);

        $this->postJson('/api/v1/auth/login', ['email' => 'paie@insp.test', 'password' => self::PASSWORD])
            ->assertStatus(403)->assertJsonPath('error.code', 'mfa_required');
    }

    public function test_validation_errors_are_translated(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => 'pas-un-email'], ['Accept-Language' => 'fr'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonPath('error.errors.email.0', 'Le champ adresse e-mail doit être une adresse e-mail valide.')
            ->assertJsonPath('error.errors.password.0', 'Le champ mot de passe est obligatoire.');

        $this->postJson('/api/v1/auth/login', ['email' => 'pas-un-email'], ['Accept-Language' => 'en'])
            ->assertStatus(422)
            ->assertJsonPath('error.errors.password.0', 'The password field is required.');
    }

    public function test_unauthenticated_requests_get_a_json_401(): void
    {
        $this->getJson('/api/v1/auth/me', ['Accept-Language' => 'en'])
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'unauthenticated')
            ->assertJsonPath('error.message', 'You must be signed in to access this resource.');
    }

    public function test_logout_revokes_the_token(): void
    {
        $this->createUser('rh@insp.test', [$this->createOrganization('INSP')]);
        $token = $this->login('rh@insp.test');

        $this->asToken($token)->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->asToken($token)->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_disabled_account_token_is_rejected(): void
    {
        $this->createUser('rh@insp.test', [$this->createOrganization('INSP')]);
        $token = $this->login('rh@insp.test');
        $this->owner()->table('users')->where('email', 'rh@insp.test')->update(['status' => 'disabled']);

        $this->asToken($token)->getJson('/api/v1/auth/me')->assertStatus(401);
    }
}
