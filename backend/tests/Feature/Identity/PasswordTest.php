<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Identity\Notifications\ResetPasswordNotification;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordTest extends TestCase
{
    private const NEW_PASSWORD = 'Nouveau-Mot-de-passe-2027';

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = $this->createOrganization('INSP');
        Notification::fake();
    }


    public function test_forgot_password_is_identical_for_unknown_accounts(): void
    {
        $known = $this->postJson('/api/v1/auth/password/forgot', ['email' => 'inconnu@insp.test'], ['Accept-Language' => 'en'])
            ->assertStatus(202)->json('data.message');
        $this->assertSame('If an account matches this address, a reset email has just been sent.', $known);
        Notification::assertNothingSent();
    }

    public function test_reset_flow_unlocks_the_account_and_revokes_sessions(): void
    {
        $this->createUser('rh@insp.test', [$this->org]);
        $oldToken = $this->login('rh@insp.test');
        $this->owner()->table('users')->where('email', 'rh@insp.test')->update(['status' => 'locked', 'failed_login_count' => 5, 'locale' => 'en']);

        $this->postJson('/api/v1/auth/password/forgot', ['email' => 'RH@insp.test'])->assertStatus(202);
        $token = null;
        Notification::assertSentTo(
            $this->userModel('rh@insp.test'),
            ResetPasswordNotification::class,
            function (ResetPasswordNotification $n, array $channels, $notifiable) use (&$token) {
                $token = $n->token;
                $mail = $n->toMail($notifiable);
                $this->assertStringContainsString('/reset-password?token=', $mail->actionUrl);

                return true;
            }
        );

        $this->postJson('/api/v1/auth/password/check', ['token' => $token, 'email' => 'rh@insp.test'])
            ->assertOk()->assertJsonPath('data.valid', true)->assertJsonPath('data.purpose', 'password_reset');

        // Mot de passe trop faible : refusé, traduit.
        $this->postJson('/api/v1/auth/password/reset', [
            'email' => 'rh@insp.test', 'token' => $token, 'password' => 'court', 'password_confirmation' => 'court',
        ], ['Accept-Language' => 'fr'])->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');

        $this->postJson('/api/v1/auth/password/reset', [
            'email' => 'rh@insp.test', 'token' => $token, 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD,
        ])->assertOk();

        $row = $this->owner()->table('users')->where('email', 'rh@insp.test')->first();
        $this->assertSame('active', $row->status);
        $this->assertSame(0, $row->failed_login_count);
        $this->asToken($oldToken)->getJson('/api/v1/auth/me')->assertStatus(401);
        $this->postJson('/api/v1/auth/login', ['email' => 'rh@insp.test', 'password' => self::NEW_PASSWORD])->assertOk();

        // Lien à usage unique.
        $this->postJson('/api/v1/auth/password/reset', [
            'email' => 'rh@insp.test', 'token' => $token, 'password' => self::NEW_PASSWORD.'x', 'password_confirmation' => self::NEW_PASSWORD.'x',
        ])->assertStatus(422)->assertJsonPath('error.code', 'invalid_reset_token');
    }

    public function test_reset_token_is_bound_to_the_email(): void
    {
        $this->createUser('rh@insp.test', [$this->org]);
        $this->createUser('autre@insp.test', [$this->org]);
        $this->postJson('/api/v1/auth/password/forgot', ['email' => 'rh@insp.test'])->assertStatus(202);
        $token = null;
        Notification::assertSentTo($this->userModel('rh@insp.test'), ResetPasswordNotification::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $this->postJson('/api/v1/auth/password/reset', [
            'email' => 'autre@insp.test', 'token' => $token, 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD,
        ])->assertStatus(422)->assertJsonPath('error.code', 'invalid_reset_token');
    }

    public function test_disabled_accounts_receive_no_link(): void
    {
        $this->createUser('ancien@insp.test', [$this->org], attributes: ['status' => 'disabled']);
        $this->postJson('/api/v1/auth/password/forgot', ['email' => 'ancien@insp.test'])->assertStatus(202);
        Notification::assertNothingSent();
    }

    public function test_change_password_requires_the_current_one(): void
    {
        $this->createUser('rh@insp.test', [$this->org]);
        $token = $this->login('rh@insp.test');
        $other = $this->login('rh@insp.test');

        $this->asToken($token)->putJson('/api/v1/me/password', [
            'current_password' => 'faux', 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD,
        ])->assertStatus(422)->assertJsonPath('error.code', 'invalid_password');

        $this->asToken($token)->putJson('/api/v1/me/password', [
            'current_password' => self::PASSWORD, 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD,
        ])->assertOk();

        $this->asToken($token)->getJson('/api/v1/auth/me')->assertOk();
        $this->asToken($other)->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    private function userModel(string $email): User
    {
        $id = $this->owner()->table('users')->where('email', $email)->value('id');
        $user = new User;
        $user->forceFill(['id' => $id, 'email' => $email]);
        $user->exists = true;

        return $user;
    }
}
