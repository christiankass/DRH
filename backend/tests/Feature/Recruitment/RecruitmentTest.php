<?php

namespace Tests\Feature\Recruitment;

use Tests\TestCase;

class RecruitmentTest extends TestCase
{
    private string $insp;

    private string $hr;

    /** Second gestionnaire du recrutement (validation des besoins par une autre personne). */
    private string $drh;

    private array $ref = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->insp = $this->createOrganization('INSP');
        $permissions = ['organizations.view', 'organizations.manage', 'employees.view', 'employees.manage', 'contracts.view', 'contracts.manage',
            'recruitment.view', 'recruitment.manage'];
        $this->createUser('rh@insp.test', [$this->insp], [$this->insp => $permissions]);
        $this->createUser('drh@insp.test', [$this->insp], [$this->insp => $permissions]);
        $this->hr = $this->login('rh@insp.test');
        $this->drh = $this->login('drh@insp.test');
        $type = $this->make('org-unit-types', ['code' => 'SVC', 'name' => ['fr' => 'Service'], 'hierarchy_level' => 1]);
        $this->ref['lab'] = $this->make('departments', ['code' => 'LAB', 'name' => ['fr' => 'Laboratoire'], 'org_unit_type_id' => $type['id'], 'valid_from' => '2020-01-01']);
        $this->ref['tech'] = $this->make('positions', ['code' => 'TECH', 'title' => ['fr' => 'Technicien de laboratoire', 'en' => 'Laboratory technician'],
            'department_id' => $this->ref['lab']['id']]);
        $this->ref['cdd'] = $this->make('contract-types', ['code' => 'CDD', 'name' => ['fr' => 'Contrat à durée déterminée'], 'has_end_date' => true]);
    }

    private function make(string $path, array $body, ?string $token = null): array
    {
        return $this->asToken($token ?? $this->hr)->postJson("/api/v1/{$path}", $body)->assertCreated()->json('data');
    }

    private function act(string $path, array $body = [], ?string $token = null)
    {
        return $this->asToken($token ?? $this->hr)->postJson("/api/v1/{$path}", $body);
    }

    private function candidate(string $name, string $doc): array
    {
        return $this->make('candidates', ['last_name' => $name, 'sex' => 'F', 'id_document_type_code' => 'passport', 'id_document_number' => $doc,
            'email' => strtolower($name).'@mail.test', 'highest_degree' => 'Licence en biologie', 'years_of_experience' => 3, 'consent' => true]);
    }

    public function test_full_recruitment_cycle_ends_with_an_employee_file(): void
    {
        // Plan et besoin : le besoin est validé par une autre personne que son auteur.
        $plan = $this->make('recruitment-plans', ['code' => 'PR-2026', 'name' => ['fr' => 'Plan 2026', 'en' => '2026 plan'], 'fiscal_year' => 2026]);
        $need = $this->make('recruitment-needs', ['recruitment_plan_id' => $plan['id'], 'department_id' => $this->ref['lab']['id'],
            'position_id' => $this->ref['tech']['id'], 'headcount' => 1, 'justification' => 'Renforcement de la surveillance génomique', 'priority' => 'high']);
        $this->assertFalse($need['can_validate']);
        $this->act("recruitment-needs/{$need['id']}/validate")->assertForbidden()->assertJsonPath('error.code', 'same_requester');
        // Offre impossible tant que le besoin n'est pas validé.
        $this->act('recruitment-offers', ['recruitment_need_id' => $need['id'], 'title' => ['fr' => 'Technicien'], 'description' => ['fr' => 'Analyses']])
            ->assertStatus(409)->assertJsonPath('error.code', 'need_not_validated');
        $this->act("recruitment-needs/{$need['id']}/validate", [], $this->drh)->assertOk()->assertJsonPath('data.status', 'validated');
        $this->asToken($this->hr)->getJson("/api/v1/recruitment-plans/{$plan['id']}")->assertJsonPath('data.headcount', 1);

        // Offre bilingue, référence automatique, publication.
        $offer = $this->make('recruitment-offers', ['recruitment_need_id' => $need['id'], 'contract_type_id' => $this->ref['cdd']['id'],
            'title' => ['fr' => 'Technicien de laboratoire', 'en' => 'Laboratory technician'],
            'description' => ['fr' => str_repeat('Analyses de biologie moléculaire. ', 20), 'en' => 'Molecular biology analyses.']]);
        $this->assertMatchesRegularExpression('/^OFF-\d{4}-00001$/', $offer['reference_number']);
        $this->assertSame(1, $offer['openings']);
        $this->assertSame($this->ref['tech']['id'], $offer['position_id']);

        $a = $this->candidate('Mbuyi', 'P001');
        $b = $this->candidate('Kasongo', 'P002');
        $this->act('candidates', ['last_name' => 'Mbuyi', 'sex' => 'F', 'id_document_type_code' => 'passport', 'id_document_number' => 'P001', 'consent' => true])
            ->assertStatus(409)->assertJsonPath('error.code', 'candidate_exists');
        $this->act('candidates', ['last_name' => 'Sans', 'sex' => 'M'])->assertUnprocessable()->assertJsonValidationErrorFor('consent', 'error.errors');

        $this->act('applications', ['recruitment_offer_id' => $offer['id'], 'candidate_id' => $a['id']])->assertStatus(409)->assertJsonPath('error.code', 'offer_not_open');
        $this->act("recruitment-offers/{$offer['id']}/publish")->assertOk()->assertJsonPath('data.status', 'published');
        $this->assertSame('in_recruitment', $this->owner()->table('recruitment_needs')->where('id', $need['id'])->value('status'));
        $appA = $this->make('applications', ['recruitment_offer_id' => $offer['id'], 'candidate_id' => $a['id']]);
        $appB = $this->make('applications', ['recruitment_offer_id' => $offer['id'], 'candidate_id' => $b['id']]);
        $this->act('applications', ['recruitment_offer_id' => $offer['id'], 'candidate_id' => $a['id']])->assertUnprocessable();

        // Présélection, test écrit et entretien : chaque note fait avancer la candidature.
        $this->act("applications/{$appA['id']}/shortlist")->assertOk()->assertJsonPath('data.status', 'shortlisted');
        $this->make('candidate-evaluations', ['application_id' => $appA['id'], 'evaluation_type' => 'written_test', 'score' => 16, 'max_score' => 20]);
        $this->assertSame('tested', $this->owner()->table('applications')->where('id', $appA['id'])->value('status'));
        $this->make('candidate-evaluations', ['application_id' => $appA['id'], 'evaluation_type' => 'interview', 'score' => 70, 'max_score' => 100]);
        $this->assertSame('interviewed', $this->owner()->table('applications')->where('id', $appA['id'])->value('status'));
        $this->make('candidate-evaluations', ['application_id' => $appB['id'], 'evaluation_type' => 'screening', 'score' => 9, 'max_score' => 10]);
        $this->act('candidate-evaluations', ['application_id' => $appB['id'], 'evaluation_type' => 'interview', 'score' => 12, 'max_score' => 10])
            ->assertUnprocessable()->assertJsonValidationErrorFor('score', 'error.errors');

        // Classement : A = moyenne(80, 70) = 75 ; B = 90.
        $this->act("recruitment-offers/{$offer['id']}/rank")->assertOk()->assertJsonPath('data.status', 'selection');
        $ranked = $this->asToken($this->hr)->getJson("/api/v1/applications?recruitment_offer_id={$offer['id']}")->assertOk()->json('data');
        $this->assertSame([$appB['id'], $appA['id']], array_column($ranked, 'id'));
        $this->assertEquals([90, 75], array_column($ranked, 'total_score'));
        $this->assertSame([1, 2], array_column($ranked, 'final_rank'));

        // Décision et engagement : dossier agent créé à partir de l'identité du candidat.
        $this->act("applications/{$appA['id']}/hire", ['hire_date' => '2026-03-01'])->assertStatus(409);
        $this->act("applications/{$appB['id']}/select")->assertOk()->assertJsonPath('data.status', 'selected');
        $this->act("applications/{$appA['id']}/reject", ['comment' => 'Classé second'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $hired = $this->act("applications/{$appB['id']}/hire", ['hire_date' => '2026-03-01', 'create_contract' => true, 'contract_end_date' => '2027-02-28'])
            ->assertOk()->assertJsonPath('data.status', 'hired')->json('data');
        $employee = $this->asToken($this->hr)->getJson("/api/v1/employees/{$hired['hired_employee_id']}")->assertOk()->json('data');
        $this->assertSame('Kasongo', $employee['last_name']);
        $this->assertSame($b['person_id'], $this->owner()->table('employees')->where('id', $hired['hired_employee_id'])->value('person_id'));
        $this->assertSame($this->ref['lab']['id'], $this->owner()->table('employee_assignments')->where('employee_id', $hired['hired_employee_id'])->value('department_id'));
        $contract = $this->owner()->table('employment_contracts')->where('employee_id', $hired['hired_employee_id'])->first();
        $this->assertSame('draft', $contract->status);
        $this->assertSame($this->ref['cdd']['id'], $contract->contract_type_id);
        $this->assertSame('kasongo@mail.test', $this->owner()->table('employee_contacts')->where('employee_id', $hired['hired_employee_id'])->where('contact_type', 'email')->value('value'));

        // Offre achevée, besoin pourvu, fiche d'engagement.
        $this->asToken($this->hr)->getJson("/api/v1/recruitment-offers/{$offer['id']}")->assertJsonPath('data.status', 'completed')->assertJsonPath('data.hired', 1);
        $this->assertSame('filled', $this->owner()->table('recruitment_needs')->where('id', $need['id'])->value('status'));
        $sheet = $this->asToken($this->hr)->getJson("/api/v1/applications/{$appB['id']}/engagement")->assertOk()->json('data');
        $this->assertSame('ENG-'.$sheet['employee']['employee_number'], $sheet['contract']['reference_number']);
        $this->assertSame('Laboratoire', $sheet['assignment']['department']['fr']);
    }

    public function test_openings_limit_and_permissions(): void
    {
        $this->createUser('agent@insp.test', [$this->insp], [$this->insp => ['employees.view']]);
        $agent = $this->login('agent@insp.test');
        $this->asToken($agent)->getJson('/api/v1/recruitment-offers')->assertForbidden();

        $offer = $this->make('recruitment-offers', ['title' => ['fr' => 'Chauffeur'], 'description' => ['fr' => 'Conduite']]);
        $this->act("recruitment-offers/{$offer['id']}/publish")->assertOk();
        $apps = [];
        foreach (['A1', 'A2'] as $doc) {
            $c = $this->candidate("Cand{$doc}", $doc);
            $app = $this->make('applications', ['recruitment_offer_id' => $offer['id'], 'candidate_id' => $c['id']]);
            $this->act("applications/{$app['id']}/shortlist")->assertOk();
            $this->act("applications/{$app['id']}/select")->assertOk();
            $apps[] = $app;
        }
        $this->act("applications/{$apps[0]['id']}/hire", ['hire_date' => '2026-03-01', 'department_id' => $this->ref['lab']['id']])->assertOk();
        // Un seul poste : l'offre est achevée, le second engagement est refusé.
        $this->act("applications/{$apps[1]['id']}/hire", ['hire_date' => '2026-03-01'])->assertStatus(409);
        $this->act("applications/{$apps[1]['id']}/withdraw")->assertOk()->assertJsonPath('data.status', 'withdrawn');
        $this->asToken($this->hr, locale: 'en')->getJson("/api/v1/recruitment-offers/{$offer['id']}")->assertJsonPath('data.status', 'completed');
        $this->assertTrue($this->owner()->table('audit_logs')->where('entity_id', $apps[0]['id'])->where('action', 'approve')->exists());
    }
}
