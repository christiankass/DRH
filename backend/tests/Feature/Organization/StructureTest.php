<?php

namespace Tests\Feature\Organization;

use Tests\TestCase;

class StructureTest extends TestCase
{
    private string $insp;

    private string $cousp;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->insp = $this->createOrganization('INSP');
        $this->cousp = $this->createOrganization('COUSP');
        $this->createUser('rh@insp.test', [$this->insp], [$this->insp => ['organizations.view', 'organizations.manage']]);
        $this->token = $this->login('rh@insp.test');
    }

    private function create(string $path, array $body): array
    {
        return $this->asToken($this->token)->postJson("/api/v1/{$path}", $body)->assertCreated()->json('data');
    }

    /** Petit organigramme : DG > Direction scientifique > Service laboratoire. */
    private function seedChart(): array
    {
        $dg = $this->create('org-unit-types', ['code' => 'DG', 'name' => ['fr' => 'Direction générale', 'en' => 'Directorate general'], 'hierarchy_level' => 1]);
        $dir = $this->create('org-unit-types', ['code' => 'DIR', 'name' => ['fr' => 'Direction', 'en' => 'Directorate'], 'hierarchy_level' => 2]);
        $svc = $this->create('org-unit-types', ['code' => 'SVC', 'name' => ['fr' => 'Service', 'en' => 'Unit'], 'hierarchy_level' => 4]);
        $site = $this->create('sites', ['code' => 'KIN', 'name' => ['fr' => 'Siège', 'en' => 'Head office'], 'site_type' => 'head_office', 'city' => 'Kinshasa']);

        $since = now()->subMonth()->toDateString();
        $root = $this->create('departments', ['valid_from' => $since, 'code' => 'DG', 'name' => ['fr' => 'Direction générale', 'en' => 'Directorate general'], 'org_unit_type_id' => $dg['id'], 'site_id' => $site['id']]);
        $science = $this->create('departments', ['valid_from' => $since, 'code' => 'DS', 'name' => ['fr' => 'Direction scientifique'], 'org_unit_type_id' => $dir['id'], 'parent_id' => $root['id']]);
        $lab = $this->create('departments', ['valid_from' => $since, 'code' => 'LAB', 'name' => ['fr' => 'Service laboratoire', 'en' => 'Laboratory unit'], 'org_unit_type_id' => $svc['id'], 'parent_id' => $science['id']]);

        return compact('dg', 'dir', 'svc', 'site', 'root', 'science', 'lab');
    }

    public function test_org_chart_tree_in_both_languages(): void
    {
        $chart = $this->seedChart();
        $grade = $this->create('job-grades', ['code' => 'G1', 'name' => ['fr' => 'Grade 1']]);
        $this->create('positions', ['code' => 'CHEF-LAB', 'title' => ['fr' => 'Chef du laboratoire', 'en' => 'Head of laboratory'], 'department_id' => $chart['lab']['id'], 'job_grade_id' => $grade['id'], 'is_unit_head' => true, 'budgeted_headcount' => 1]);
        $this->create('positions', ['code' => 'TECH-LAB', 'title' => ['fr' => 'Technicien de laboratoire'], 'department_id' => $chart['lab']['id'], 'budgeted_headcount' => 4]);

        $tree = $this->asToken($this->token, locale: 'en')->getJson('/api/v1/departments?tree=1')->assertOk()->json('data');
        $this->assertCount(1, $tree);
        $this->assertSame('Directorate general', $tree[0]['name_display']);
        $science = $tree[0]['children'][0];
        // Pas de traduction anglaise : repli sur le français.
        $this->assertSame('Direction scientifique', $science['name_display']);
        $lab = $science['children'][0];
        $this->assertSame('LAB', $lab['code']);
        $this->assertSame(2, $lab['positions_count']);
        $this->assertSame(5, $lab['budgeted_headcount']);
        $this->assertSame('Head of laboratory', $lab['head_position']['title_display']);

        $this->asToken($this->token)->getJson('/api/v1/positions?vacant_only=1')->assertOk()->assertJsonPath('meta.total', 2);
        $this->asToken($this->token)->getJson('/api/v1/organizations/current')->assertOk()
            ->assertJsonPath('data.code', 'INSP')
            ->assertJsonPath('data.stats.departments', 3)
            ->assertJsonPath('data.stats.vacancies', 5);
    }

    public function test_cycles_are_refused(): void
    {
        $chart = $this->seedChart();
        $this->asToken($this->token)->patchJson("/api/v1/departments/{$chart['root']['id']}", ['parent_id' => $chart['lab']['id']])
            ->assertStatus(422)->assertJsonPath('error.code', 'org_chart_cycle');
    }

    public function test_closing_a_unit_closes_its_sub_units_and_keeps_history(): void
    {
        $chart = $this->seedChart();
        $this->asToken($this->token)->postJson("/api/v1/departments/{$chart['science']['id']}/close", ['valid_to' => now()->subDay()->toDateString()])
            ->assertOk()->assertJsonPath('data.is_active', false);

        $tree = $this->asToken($this->token)->getJson('/api/v1/departments?tree=1')->json('data');
        $this->assertCount(1, $tree);
        $this->assertSame([], $tree[0]['children']);
        // L'historique reste consultable.
        $this->asToken($this->token)->getJson('/api/v1/departments?include_closed=1')->assertJsonPath('meta.total', 3);
        $this->asToken($this->token)->getJson('/api/v1/departments?tree=1&date='.now()->subWeek()->toDateString())
            ->assertJsonPath('data.0.children.0.code', 'DS');
    }

    public function test_items_in_use_cannot_be_deleted_and_codes_are_unique(): void
    {
        $chart = $this->seedChart();
        $this->asToken($this->token)->deleteJson("/api/v1/org-unit-types/{$chart['svc']['id']}")->assertStatus(409)->assertJsonPath('error.code', 'in_use');
        $this->asToken($this->token)->deleteJson("/api/v1/sites/{$chart['site']['id']}")->assertStatus(409);
        $this->asToken($this->token)->deleteJson("/api/v1/departments/{$chart['science']['id']}")->assertStatus(409);
        $this->asToken($this->token)->deleteJson("/api/v1/departments/{$chart['lab']['id']}")->assertNoContent();

        $this->asToken($this->token, locale: 'en')->postJson('/api/v1/sites', ['code' => 'KIN', 'name' => ['fr' => 'Doublon']])
            ->assertStatus(422)->assertJsonPath('error.errors.code.0', 'This code is already used in the institution.');

        // Le même code reste libre dans une autre institution.
        $this->createUser('rh@cousp.test', [$this->cousp], [$this->cousp => ['organizations.view', 'organizations.manage']]);
        $other = $this->login('rh@cousp.test');
        $this->asToken($other)->postJson('/api/v1/sites', ['code' => 'KIN', 'name' => ['fr' => 'Siège COUSP']])->assertCreated();
    }

    public function test_references_from_another_institution_are_rejected(): void
    {
        $chart = $this->seedChart();
        $this->createUser('rh@cousp.test', [$this->cousp], [$this->cousp => ['organizations.view', 'organizations.manage']]);
        $other = $this->login('rh@cousp.test');
        $type = $this->asToken($other)->postJson('/api/v1/org-unit-types', ['code' => 'DG', 'name' => ['fr' => 'DG'], 'hierarchy_level' => 1])->json('data.id');

        $this->asToken($other)->postJson('/api/v1/departments', ['code' => 'X', 'name' => ['fr' => 'X'], 'org_unit_type_id' => $type, 'parent_id' => $chart['root']['id']])
            ->assertStatus(422)->assertJsonValidationErrorFor('parent_id', 'error.errors');
        $this->asToken($other)->getJson("/api/v1/departments/{$chart['root']['id']}")->assertStatus(404);
    }

    public function test_readers_cannot_write(): void
    {
        $this->createUser('lecteur@insp.test', [$this->insp], [$this->insp => ['organizations.view']]);
        $token = $this->login('lecteur@insp.test');
        $this->asToken($token)->getJson('/api/v1/sites')->assertOk();
        $this->asToken($token)->postJson('/api/v1/sites', ['code' => 'X', 'name' => ['fr' => 'X']])->assertStatus(403);
    }

    public function test_platform_administration_of_institutions(): void
    {
        $this->asToken($this->token)->getJson('/api/v1/platform/organizations')->assertStatus(403)->assertJsonPath('error.code', 'platform_admin_required');

        $this->createUser('national@sigrh.test', attributes: ['is_platform_admin' => true] + $this->mfaAttributes());
        $admin = $this->login('national@sigrh.test');
        $this->asToken($admin)->getJson('/api/v1/platform/organizations')->assertOk()->assertJsonCount(2, 'data');
        $id = $this->asToken($admin)->postJson('/api/v1/platform/organizations', [
            'code' => 'PNLP', 'acronym' => 'PNLP', 'organization_type' => 'program', 'default_currency' => 'CDF',
            'name' => ['fr' => 'Programme national de lutte contre le paludisme', 'en' => 'National malaria control programme'],
        ])->assertCreated()->json('data.id');
        $this->asToken($admin)->patchJson("/api/v1/platform/organizations/{$id}", ['status' => 'onboarding'])
            ->assertOk()->assertJsonPath('data.status', 'onboarding');
        $this->assertTrue($this->owner()->table('audit_logs')->where('entity_id', $id)->where('action', 'create')->exists());
    }
}
