<?php

namespace Tests\Feature\Reporting;

use Tests\TestCase;

class ReportingTest extends TestCase
{
    private const HR = ['organizations.manage', 'organizations.view', 'employees.view', 'employees.manage', 'reports.view', 'reports.export', 'settings.manage'];

    private string $insp;

    private string $hr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->insp = $this->createOrganization('INSP');
        $this->createUser('rh@insp.test', [$this->insp], [$this->insp => self::HR], $this->mfaAttributes());
        $this->hr = $this->login('rh@insp.test');
        $type = $this->make('org-unit-types', ['code' => 'SVC', 'name' => ['fr' => 'Service', 'en' => 'Unit'], 'hierarchy_level' => 1]);
        $lab = $this->make('departments', ['code' => 'LAB', 'name' => ['fr' => 'Laboratoire', 'en' => 'Laboratory'], 'org_unit_type_id' => $type['id'], 'valid_from' => '2000-01-01']);
        $this->make('positions', ['code' => 'BIO', 'title' => ['fr' => 'Biologiste', 'en' => 'Biologist'], 'department_id' => $lab['id'], 'budgeted_headcount' => 3]);
        foreach ([['Kabasele', 'F', '1980-03-01'], ['Lukusa', 'F', '1992-07-15'], ['Mbuyi', 'M', '1965-01-10']] as [$name, $sex, $birth]) {
            $this->make('employees', ['last_name' => $name, 'sex' => $sex, 'birth_date' => $birth, 'hire_date' => '2015-01-01', 'department_id' => $lab['id']]);
        }
        // Une autre institution ne doit jamais apparaître dans les chiffres.
        $other = $this->createOrganization('CNTS');
        $this->createUser('rh@cnts.test', [$other], [$other => ['employees.manage', 'employees.view']]);
        $this->asToken($this->login('rh@cnts.test'))->postJson('/api/v1/employees', ['last_name' => 'Autre', 'sex' => 'M', 'hire_date' => '2015-01-01'])->assertCreated();
    }

    private function make(string $path, array $body): array
    {
        return $this->asToken($this->hr)->postJson("/api/v1/{$path}", $body)->assertCreated()->json('data');
    }

    public function test_dashboards_are_scoped_to_the_institution(): void
    {
        $overview = $this->asToken($this->hr)->getJson('/api/v1/reports/overview')->assertOk()->json('data');
        $this->assertSame(3, $overview['headcount']);
        $this->assertSame(2, $overview['women']);
        $this->assertEquals(66.7, $overview['women_rate']);
        $this->assertNull($overview['contracts_expiring']);

        $workforce = $this->asToken($this->hr)->getJson('/api/v1/reports/workforce')->assertOk()->json('data');
        $this->assertSame('Laboratoire', $workforce['department'][0]['label']);
        $this->assertSame(3, $workforce['department'][0]['headcount']);
        $this->assertNotEmpty($workforce['age_bands']);
        $this->asToken($this->hr, locale: 'en')->getJson('/api/v1/reports/workforce?dimension=department')->assertJsonPath('data.department.0.label', 'Laboratory');

        $this->asToken($this->hr)->getJson('/api/v1/reports/positions')->assertOk()->assertJsonPath('meta.budgeted', 3);
        $this->asToken($this->hr)->getJson('/api/v1/reports/attendance?month=2026-11')->assertOk()->assertJsonPath('meta.month', '2026-11');
        // Pas d'âge limite paramétré : aucune prévision de retraite.
        $this->asToken($this->hr)->getJson('/api/v1/reports/retirements')->assertOk()->assertJsonPath('data.age_limit', null)->assertJsonPath('data.forecast', []);

        $this->createUser('agent@insp.test', [$this->insp], [$this->insp => ['employees.view']]);
        $this->asToken($this->login('agent@insp.test'))->getJson('/api/v1/reports/overview')->assertForbidden();
    }

    public function test_exports_are_registered_and_personal_data_needs_a_reason(): void
    {
        $this->asToken($this->hr)->postJson('/api/v1/data-exports', ['export_type' => 'directory'])->assertStatus(422)
            ->assertJsonValidationErrorFor('justification', 'error.errors');
        $export = $this->make('data-exports', ['export_type' => 'directory', 'justification' => 'Recensement demandé par le ministère']);
        $csv = $this->asToken($this->hr)->get("/api/v1{$export['download_path']}")->assertOk()->streamedContent();
        $this->assertStringContainsString('Matricule', $csv);
        $this->assertStringContainsString('KABASELE', mb_strtoupper($csv));
        $this->assertStringNotContainsString('Autre', $csv);
        // Lien à usage unique.
        $this->asToken($this->hr)->get("/api/v1{$export['download_path']}")->assertStatus(410);
        $this->assertTrue($this->owner()->table('audit_logs')->where('entity_id', $export['id'])->where('action', 'export')->where('is_sensitive', true)->exists());

        $agg = $this->make('data-exports', ['export_type' => 'workforce']);
        $this->asToken($this->hr)->get("/api/v1{$agg['download_path']}")->assertOk();
        $registry = $this->asToken($this->hr)->getJson('/api/v1/data-exports')->assertOk()->json('data');
        $this->assertCount(2, $registry);
        $this->assertSame(3, collect($registry)->firstWhere('export_type', 'directory')['row_count']);

        // Un autre compte ne télécharge pas l'export d'autrui.
        $this->createUser('rh2@insp.test', [$this->insp], [$this->insp => ['reports.export']], $this->mfaAttributes());
        $other = $this->make('data-exports', ['export_type' => 'positions']);
        $this->asToken($this->login('rh2@insp.test'))->get("/api/v1{$other['download_path']}")->assertNotFound();
    }
}
