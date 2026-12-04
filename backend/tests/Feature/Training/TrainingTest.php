<?php

namespace Tests\Feature\Training;

use Illuminate\Support\Str;
use Tests\TestCase;

class TrainingTest extends TestCase
{
    private string $insp;

    private string $hr;

    private array $ref = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->insp = $this->createOrganization('INSP');
        $this->createUser('rh@insp.test', [$this->insp], [$this->insp => ['organizations.view', 'organizations.manage', 'employees.view', 'employees.manage',
            'training.view', 'training.manage']]);
        $this->hr = $this->login('rh@insp.test');
        $type = $this->make('org-unit-types', ['code' => 'SVC', 'name' => ['fr' => 'Service'], 'hierarchy_level' => 1]);
        $this->ref['lab'] = $this->make('departments', ['code' => 'LAB', 'name' => ['fr' => 'Laboratoire'], 'org_unit_type_id' => $type['id'], 'valid_from' => '2020-01-01']);
        foreach (['Mbuyi', 'Kasongo', 'Ilunga'] as $name) {
            $this->ref[$name] = $this->make('employees', ['last_name' => $name, 'sex' => 'F', 'hire_date' => '2020-01-01', 'department_id' => $this->ref['lab']['id']]);
        }
    }

    private function make(string $path, array $body): array
    {
        return $this->asToken($this->hr)->postJson("/api/v1/{$path}", $body)->assertCreated()->json('data');
    }

    private function act(string $path, array $body = [])
    {
        return $this->asToken($this->hr)->postJson("/api/v1/{$path}", $body);
    }

    public function test_session_capacity_results_update_competencies_and_certifications(): void
    {
        // Compétence nationale (lecture seule) et compétence de l'institution.
        $national = (string) Str::uuid7();
        $this->owner()->table('competencies')->insert(['id' => $national, 'code' => 'PCI', 'name' => json_encode(['fr' => 'Prévention des infections', 'en' => 'Infection prevention'])]);
        $this->asToken($this->hr)->getJson('/api/v1/competencies')->assertOk()->assertJsonPath('data.0.is_national', true);
        $this->asToken($this->hr)->patchJson("/api/v1/competencies/{$national}", ['domain_code' => 'x'])->assertStatus(409);
        $this->act('competencies', ['code' => 'PCI', 'name' => ['fr' => 'Doublon']])->assertStatus(409)->assertJsonPath('error.code', 'duplicate_code');
        $seq = $this->make('competencies', ['code' => 'SEQ', 'name' => ['fr' => 'Séquençage', 'en' => 'Sequencing'], 'domain_code' => 'laboratory']);

        // Programme certifiant qui développe deux compétences.
        $program = $this->make('training-programs', ['code' => 'GEN-01', 'title' => ['fr' => 'Surveillance génomique', 'en' => 'Genomic surveillance'],
            'duration_hours' => 40, 'is_certifying' => true,
            'competencies' => [['competency_id' => $seq['id'], 'target_level' => 3], ['competency_id' => $national, 'target_level' => 2]]]);
        $this->assertSame('PCI (2), SEQ (3)', $program['competencies_label']);

        // Ilunga est déjà au niveau 4 en séquençage : la formation ne le fait pas baisser.
        $this->make('employee-competencies', ['employee_id' => $this->ref['Ilunga']['id'], 'competency_id' => $seq['id'], 'level' => 4, 'source' => 'supervisor']);
        $need = $this->make('training-needs', ['employee_id' => $this->ref['Mbuyi']['id'], 'competency_id' => $seq['id'],
            'description' => 'Maîtriser le séquençage', 'source' => 'supervisor', 'priority' => 'high']);

        $session = $this->make('training-sessions', ['training_program_id' => $program['id'], 'code' => 'GEN-01-S1', 'start_date' => '2026-02-02',
            'end_date' => '2026-02-06', 'capacity' => 2, 'provider_name' => 'INRB', 'cost_amount' => 1500, 'cost_currency' => 'USD', 'language' => 'fr']);
        $mbuyi = $this->make('employee-trainings', ['employee_id' => $this->ref['Mbuyi']['id'], 'training_session_id' => $session['id']]);
        $this->assertSame('2026-02-02', $mbuyi['start_date']);
        $ilunga = $this->make('employee-trainings', ['employee_id' => $this->ref['Ilunga']['id'], 'training_session_id' => $session['id']]);
        $this->act('employee-trainings', ['employee_id' => $this->ref['Kasongo']['id'], 'training_session_id' => $session['id']])
            ->assertStatus(409)->assertJsonPath('error.code', 'session_full');
        $this->act('employee-trainings', ['employee_id' => $this->ref['Mbuyi']['id'], 'training_session_id' => $session['id']])->assertStatus(422);
        $this->asToken($this->hr)->getJson("/api/v1/training-sessions/{$session['id']}")->assertJsonPath('data.seats_left', 0);

        // Résultat seulement une fois la session commencée.
        $this->act("employee-trainings/{$mbuyi['id']}/result", ['status' => 'completed'])->assertStatus(409)->assertJsonPath('error.code', 'session_not_started');
        $this->act("training-sessions/{$session['id']}/start")->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->act("employee-trainings/{$mbuyi['id']}/result", ['status' => 'completed', 'score' => 16, 'evaluation_rating' => 5])->assertOk();
        $this->act("employee-trainings/{$ilunga['id']}/result", ['status' => 'completed'])->assertOk();
        $this->act("training-sessions/{$session['id']}/complete")->assertOk();

        // Compétences au niveau visé (sans baisse), attestation, besoin traité.
        $matrix = $this->asToken($this->hr)->getJson("/api/v1/competency-matrix?department_id={$this->ref['lab']['id']}")->assertOk()->json('data');
        $levels = collect($matrix['employees'])->keyBy('employee_number')->map(fn ($e) => $e['levels']);
        $this->assertSame(3, $levels[$this->ref['Mbuyi']['employee_number']][$seq['id']]);
        $this->assertSame(2, $levels[$this->ref['Mbuyi']['employee_number']][$national]);
        $this->assertSame(4, $levels[$this->ref['Ilunga']['employee_number']][$seq['id']]);
        $this->assertEquals(3.5, collect($matrix['competencies'])->firstWhere('code', 'SEQ')['average_level']);
        $certs = $this->asToken($this->hr)->getJson("/api/v1/employee-certifications?employee_id={$this->ref['Mbuyi']['id']}")->json('data');
        $this->assertSame('Surveillance génomique', $certs[0]['name']);
        $this->assertSame('INRB', $certs[0]['issuer']);
        $this->asToken($this->hr)->getJson("/api/v1/training-needs/{$need['id']}")->assertJsonPath('data.status', 'addressed');
        $this->assertSame(1, $this->owner()->table('employee_competencies')->where('employee_id', $this->ref['Ilunga']['id'])->where('competency_id', $seq['id'])->count());

        // L'historique de compétences ne se modifie pas.
        $row = $this->asToken($this->hr)->getJson("/api/v1/employee-competencies?employee_id={$this->ref['Ilunga']['id']}")->json('data.0');
        $this->asToken($this->hr)->deleteJson("/api/v1/employee-competencies/{$row['id']}")->assertStatus(409);
    }

    public function test_external_training_certification_expiry_and_portal(): void
    {
        $ext = $this->make('employee-trainings', ['employee_id' => $this->ref['Kasongo']['id'], 'external_title' => 'Biosécurité niveau 3',
            'external_provider' => 'OMS', 'start_date' => '2025-05-01', 'end_date' => '2025-05-03']);
        $this->assertSame('completed', $ext['status']);
        $this->assertTrue($ext['is_external']);
        $this->act('employee-trainings', ['employee_id' => $this->ref['Kasongo']['id']])->assertStatus(422);

        $soon = now()->addDays(30)->toDateString();
        $this->make('employee-certifications', ['employee_id' => $this->ref['Kasongo']['id'], 'name' => 'Biosécurité', 'issued_on' => '2025-05-03', 'expires_on' => $soon]);
        $this->make('employee-certifications', ['employee_id' => $this->ref['Mbuyi']['id'], 'name' => 'Permis', 'issued_on' => '2025-01-01', 'expires_on' => '2035-01-01']);
        $expiring = $this->asToken($this->hr)->getJson('/api/v1/employee-certifications?expiring=1')->assertOk()->json('data');
        $this->assertCount(1, $expiring);
        $this->assertSame('expiring', $expiring[0]['status']);
        $this->act('employee-certifications', ['employee_id' => $this->ref['Kasongo']['id'], 'name' => 'X', 'issued_on' => '2025-05-03', 'expires_on' => '2025-01-01'])
            ->assertStatus(422);

        // Portail : sans dossier agent rattaché, refus explicite.
        $this->asToken($this->hr)->getJson('/api/v1/me/trainings')->assertStatus(403)->assertJsonPath('error.code', 'no_employee_record');
        $this->owner()->table('user_organizations')->where('organization_id', $this->insp)->update(['employee_id' => $this->ref['Kasongo']['id']]);
        $this->asToken($this->hr, locale: 'en')->getJson('/api/v1/me/trainings')->assertOk()->assertJsonPath('data.0.title', 'Biosécurité niveau 3');
    }
}
