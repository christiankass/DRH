<?php

namespace Tests\Feature\Identity;

use Tests\TestCase;

class RoleAdministrationTest extends TestCase
{
    private string $insp;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->insp = $this->createOrganization('INSP');
        $this->createUser('admin@insp.test', [$this->insp], [$this->insp => ['users.view', 'users.manage', 'roles.manage', 'leave.view', 'leave.approve']], $this->mfaAttributes());
        $this->token = $this->login('admin@insp.test');
    }

    public function test_templates_and_catalog_are_listed_in_both_languages(): void
    {
        $this->asToken($this->token, locale: 'en')->getJson('/api/v1/roles')
            ->assertOk()
            ->assertJsonFragment(['code' => 'hr_director', 'name_display' => 'HR director', 'is_template' => true]);

        $catalog = $this->asToken($this->token, locale: 'fr')->getJson('/api/v1/permissions')->assertOk()->json('data');
        $payroll = collect($catalog)->firstWhere('code', 'payroll.view');
        $this->assertSame('Consulter la paie', $payroll['name_display']);
        $this->assertTrue($payroll['is_sensitive']);
    }

    public function test_create_update_and_delete_an_institution_role(): void
    {
        $id = $this->asToken($this->token)->postJson('/api/v1/roles', [
            'code' => 'chef_conges', 'name' => ['fr' => 'Valideur des congés', 'en' => 'Leave approver'],
            'permissions' => ['leave.view', 'leave.approve'],
        ])->assertCreated()->assertJsonPath('data.is_template', false)->json('data.id');

        $this->asToken($this->token)->postJson('/api/v1/roles', ['code' => 'chef_conges', 'name' => ['fr' => 'Doublon']])
            ->assertStatus(409)->assertJsonPath('error.code', 'duplicate_code');

        $this->asToken($this->token)->patchJson("/api/v1/roles/{$id}", ['permissions' => ['leave.view']])
            ->assertOk()->assertJsonPath('data.permissions', ['leave.view']);

        // Escalade : ajouter la paie, que l'administrateur ne détient pas.
        $this->asToken($this->token)->patchJson("/api/v1/roles/{$id}", ['permissions' => ['leave.view', 'payroll.view']])
            ->assertStatus(403)->assertJsonPath('error.code', 'privilege_escalation');

        // Rôle attribué : suppression refusée.
        $agent = $this->createUser('agent@insp.test', [$this->insp]);
        $this->asToken($this->token)->putJson("/api/v1/users/{$agent}/roles", ['assignments' => [['role_id' => $id]]])->assertOk();
        $this->asToken($this->token)->deleteJson("/api/v1/roles/{$id}")->assertStatus(409)->assertJsonPath('error.code', 'role_in_use');
        $this->asToken($this->token)->putJson("/api/v1/users/{$agent}/roles", ['assignments' => []])->assertOk();
        $this->asToken($this->token)->deleteJson("/api/v1/roles/{$id}")->assertNoContent();
    }

    public function test_templates_are_read_only_but_can_be_copied(): void
    {
        $unitHead = $this->owner()->table('roles')->whereNull('organization_id')->where('code', 'employee')->value('id');
        $this->asToken($this->token)->patchJson("/api/v1/roles/{$unitHead}", ['name' => ['fr' => 'Modifié']])
            ->assertStatus(403)->assertJsonPath('error.code', 'system_role_readonly');

        $this->asToken($this->token)->postJson('/api/v1/roles', ['code' => 'agent_insp', 'name' => ['fr' => 'Agent INSP'], 'copy_from' => $unitHead])
            ->assertCreated()->assertJsonPath('data.permissions', []);
    }

    public function test_validation_messages_are_bilingual(): void
    {
        $this->asToken($this->token, locale: 'en')->postJson('/api/v1/roles', ['code' => 'Mauvais Code', 'name' => ['fr' => '', 'en' => '']])
            ->assertStatus(422)
            ->assertJsonValidationErrorFor('code', 'error.errors')
            ->assertJsonValidationErrorFor('name.fr', 'error.errors');
    }
}
