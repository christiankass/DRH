<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Identity\Notifications\InvitationNotification;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class UserAdministrationTest extends TestCase
{
    private string $insp;

    private string $cousp;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->insp = $this->createOrganization('INSP');
        $this->cousp = $this->createOrganization('COUSP');
        $this->createUser('admin@insp.test', [$this->insp], [$this->insp => ['users.view', 'users.manage', 'roles.manage', 'organizations.view', 'employees.view']], $this->mfaAttributes());
        $this->token = $this->login('admin@insp.test');
    }

    private function roleId(string $code): string
    {
        return $this->owner()->table('roles')->whereNull('organization_id')->where('code', $code)->value('id');
    }

    public function test_list_contains_only_members_of_the_active_institution(): void
    {
        $this->createUser('agent@insp.test', [$this->insp]);
        $this->createUser('agent@cousp.test', [$this->cousp]);

        $this->asToken($this->token)->getJson('/api/v1/users')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.email', 'admin@insp.test')
            ->assertJsonPath('data.1.email', 'agent@insp.test');

        $this->asToken($this->token)->getJson('/api/v1/users?q=agent')->assertJsonPath('meta.total', 1);
        $other = $this->owner()->table('users')->where('email', 'agent@cousp.test')->value('id');
        $this->asToken($this->token)->getJson("/api/v1/users/{$other}")->assertStatus(404);
    }

    public function test_invite_a_new_account_with_a_role(): void
    {
        $res = $this->asToken($this->token)->postJson('/api/v1/users', [
            'email' => 'Nouveau@INSP.test', 'display_name' => 'Nouvel agent', 'locale' => 'en',
            'assignments' => [['role_id' => $this->roleId('employee')]],
        ])->assertCreated()
            ->assertJsonPath('data.email', 'nouveau@insp.test')
            ->assertJsonPath('data.status', 'invited')
            ->assertJsonPath('data.attached_existing_account', false)
            ->assertJsonPath('data.assignments.0.role_code', 'employee');

        $id = $res->json('data.id');
        Notification::assertSentTo(
            $this->owner()->table('users')->where('id', $id)->first() ? User::make()->forceFill(['id' => $id]) : null,
            InvitationNotification::class,
            function (InvitationNotification $n, $channels, $notifiable) {
                // Courriel dans la langue du destinataire.
                $this->assertSame('en', $notifiable->preferredLocale());

                return true;
            }
        );

        // L'invité choisit son mot de passe avec le lien reçu, puis se connecte.
        $token = null;
        Notification::assertSentTo(User::make()->forceFill(['id' => $id]), InvitationNotification::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });
        $this->postJson('/api/v1/auth/password/check', ['token' => $token, 'email' => 'nouveau@insp.test'])->assertJsonPath('data.purpose', 'invitation');
        $this->postJson('/api/v1/auth/password/reset', [
            'email' => 'nouveau@insp.test', 'token' => $token, 'password' => 'Bienvenue-Agent-2026', 'password_confirmation' => 'Bienvenue-Agent-2026',
        ])->assertOk();
        $this->postJson('/api/v1/auth/login', ['email' => 'nouveau@insp.test', 'password' => 'Bienvenue-Agent-2026'])->assertOk();
    }

    public function test_existing_account_of_another_institution_is_attached_not_duplicated(): void
    {
        $existing = $this->createUser('expert@cousp.test', [$this->cousp]);

        $this->asToken($this->token)->postJson('/api/v1/users', ['email' => 'expert@cousp.test', 'display_name' => 'Ignoré'])
            ->assertCreated()
            ->assertJsonPath('data.id', $existing)
            ->assertJsonPath('data.attached_existing_account', true)
            ->assertJsonPath('data.display_name', 'expert');
        Notification::assertNothingSent();
        $this->assertSame(2, $this->owner()->table('user_organizations')->where('user_id', $existing)->count());

        $this->asToken($this->token)->postJson('/api/v1/users', ['email' => 'expert@cousp.test', 'display_name' => 'X'])
            ->assertStatus(409)->assertJsonPath('error.code', 'user_already_member');
    }

    public function test_no_privilege_escalation_and_no_self_modification(): void
    {
        $agent = $this->createUser('agent@insp.test', [$this->insp]);
        $me = $this->owner()->table('users')->where('email', 'admin@insp.test')->value('id');

        // Le rôle Directeur RH contient la paie : l'administrateur ne la détient pas.
        $this->asToken($this->token)->putJson("/api/v1/users/{$agent}/roles", ['assignments' => [['role_id' => $this->roleId('hr_director')]]])
            ->assertStatus(403)->assertJsonPath('error.code', 'privilege_escalation');

        $this->asToken($this->token)->putJson("/api/v1/users/{$me}/roles", ['assignments' => []])
            ->assertStatus(403)->assertJsonPath('error.code', 'self_modification_forbidden');
        $this->asToken($this->token)->patchJson("/api/v1/users/{$me}", ['membership_status' => 'suspended'])
            ->assertStatus(403);

        $this->asToken($this->token)->putJson("/api/v1/users/{$agent}/roles", ['assignments' => [['role_id' => $this->roleId('employee')]]])
            ->assertOk()->assertJsonCount(1, 'data.assignments');
        $this->assertTrue($this->owner()->table('audit_logs')->where('action', 'permission_change')->exists());
    }

    public function test_scoped_assignment_must_target_a_site_of_the_institution(): void
    {
        $agent = $this->createUser('agent@insp.test', [$this->insp]);
        $ownSite = $this->createSite($this->insp, 'KIN');
        $otherSite = $this->createSite($this->cousp, 'LUB');

        $this->asToken($this->token)->putJson("/api/v1/users/{$agent}/roles", ['assignments' => [
            ['role_id' => $this->roleId('employee'), 'scope_type' => 'site', 'scope_id' => $otherSite],
        ]])->assertStatus(422)->assertJsonPath('error.code', 'invalid_scope');

        $this->asToken($this->token)->putJson("/api/v1/users/{$agent}/roles", ['assignments' => [
            ['role_id' => $this->roleId('employee'), 'scope_type' => 'site', 'scope_id' => $ownSite],
        ]])->assertOk()->assertJsonPath('data.assignments.0.scope_id', $ownSite);
    }

    public function test_suspend_unlock_and_reset_mfa(): void
    {
        $agent = $this->createUser('agent@insp.test', [$this->insp], attributes: ['status' => 'locked', 'failed_login_count' => 5] + $this->mfaAttributes());

        $this->asToken($this->token)->postJson("/api/v1/users/{$agent}/unlock")->assertOk()->assertJsonPath('data.status', 'active');
        $this->asToken($this->token)->postJson("/api/v1/users/{$agent}/reset-mfa")->assertOk()->assertJsonPath('data.mfa_enabled', false);

        $agentToken = $this->login('agent@insp.test');
        $this->asToken($this->token)->patchJson("/api/v1/users/{$agent}", ['membership_status' => 'suspended'])
            ->assertOk()->assertJsonPath('data.membership_status', 'suspended');
        // Rattachement suspendu : plus d'accès à l'institution.
        $this->asToken($agentToken, $this->insp)->getJson('/api/v1/sites')->assertStatus(403);
    }

    public function test_viewers_cannot_manage(): void
    {
        $this->createUser('lecteur@insp.test', [$this->insp], [$this->insp => ['users.view']]);
        $token = $this->login('lecteur@insp.test');
        $this->asToken($token)->getJson('/api/v1/users')->assertOk();
        $this->asToken($token)->getJson('/api/v1/roles')->assertOk();
        $this->asToken($token)->postJson('/api/v1/users', ['email' => 'x@insp.test', 'display_name' => 'X'])->assertStatus(403);
        $this->asToken($token)->postJson('/api/v1/roles', ['code' => 'x', 'name' => ['fr' => 'X']])->assertStatus(403);
    }
}
