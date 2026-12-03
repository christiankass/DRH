<?php

namespace Tests\Feature\Personnel;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EmployeeTest extends TestCase
{
    private string $insp;

    private string $cousp;

    private string $token;

    private array $chart;

    protected function setUp(): void
    {
        parent::setUp();
        $this->insp = $this->createOrganization('INSP');
        $this->cousp = $this->createOrganization('COUSP');
        $this->createUser('rh@insp.test', [$this->insp], [$this->insp => ['organizations.view', 'organizations.manage', 'employees.view', 'employees.manage', 'employees.view_sensitive', 'users.manage', 'settings.manage']], $this->mfaAttributes());
        $this->token = $this->login('rh@insp.test');
        $this->chart = $this->seedChart();
    }

    private function seedChart(): array
    {
        $type = $this->make('org-unit-types', ['code' => 'DIR', 'name' => ['fr' => 'Direction'], 'hierarchy_level' => 1]);
        $dept = $this->make('departments', ['code' => 'DS', 'name' => ['fr' => 'Direction scientifique', 'en' => 'Science directorate'], 'org_unit_type_id' => $type['id'], 'valid_from' => '2020-01-01']);
        $grade = $this->make('job-grades', ['code' => 'ATB1', 'name' => ['fr' => 'Attaché de bureau 1re classe']]);
        $position = $this->make('positions', ['code' => 'EPI', 'title' => ['fr' => 'Épidémiologiste', 'en' => 'Epidemiologist'], 'department_id' => $dept['id'], 'budgeted_headcount' => 2]);

        return compact('dept', 'grade', 'position');
    }

    private function make(string $path, array $body, ?string $token = null): array
    {
        return $this->asToken($token ?? $this->token)->postJson("/api/v1/{$path}", $body)->assertCreated()->json('data');
    }

    private function hire(array $extra = []): array
    {
        return $this->make('employees', array_merge([
            'last_name' => 'Mukendi', 'middle_name' => 'Kabongo', 'first_name' => 'Grâce', 'sex' => 'F',
            'birth_date' => '1985-04-12', 'id_document_type_code' => 'national_id', 'id_document_number' => 'CD-123456',
            'hire_date' => '2024-01-15', 'phone' => '+243810000000', 'email' => 'grace@example.cd',
            'emergency_contact_name' => 'Jean Mukendi', 'emergency_contact_phone' => '+243820000000',
            'department_id' => $this->chart['dept']['id'], 'position_id' => $this->chart['position']['id'],
            'job_grade_id' => $this->chart['grade']['id'], 'grade_step' => 2,
        ], $extra));
    }

    public function test_hiring_creates_a_complete_record_with_generated_number(): void
    {
        $employee = $this->hire();
        $this->assertSame('INSP-2024-00001', $employee['employee_number']);
        $this->assertSame('MUKENDI KABONGO Grâce', $employee['full_name']);
        $this->assertSame('active', $employee['lifecycle_status']);
        $this->assertSame('1985-04-12', $employee['birth_date']);
        $this->assertSame('DS', $employee['current_assignment']['department']['code']);
        $this->assertSame(2, $employee['current_grade']['step']);
        $this->assertCount(3, $employee['contacts']);
        $this->assertCount(1, $employee['status_history']);

        $second = $this->hire(['last_name' => 'Kasongo', 'id_document_number' => 'CD-999', 'hire_date' => '2024-03-01']);
        $this->assertSame('INSP-2024-00002', $second['employee_number']);

        $list = $this->asToken($this->token, locale: 'en')->getJson('/api/v1/employees?q=muken')->assertOk();
        $list->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.department.name_display', 'Science directorate')
            ->assertJsonPath('data.0.position.name_display', 'Epidemiologist');
        $this->asToken($this->token)->getJson('/api/v1/positions')->assertOk()->assertJsonPath('data.0.occupied', 2)->assertJsonPath('data.0.vacancies', 0);
    }

    public function test_employee_number_is_unique_per_institution(): void
    {
        $this->hire(['employee_number' => 'M-001']);
        $this->asToken($this->token)->postJson('/api/v1/employees', [
            'last_name' => 'Ilunga', 'sex' => 'M', 'hire_date' => '2024-02-01', 'employee_number' => 'M-001',
        ])->assertStatus(422)->assertJsonValidationErrorFor('employee_number', 'error.errors');
    }

    public function test_same_person_shared_between_institutions_keeps_one_identity(): void
    {
        $this->hire();
        $this->createUser('rh@cousp.test', [$this->cousp], [$this->cousp => ['employees.view', 'employees.manage']]);
        $cousp = $this->login('rh@cousp.test');
        $employee = $this->make('employees', ['last_name' => 'Mukendi', 'sex' => 'F', 'hire_date' => '2025-01-01',
            'id_document_type_code' => 'national_id', 'id_document_number' => 'CD-123456'], $cousp);
        $this->assertSame('COUSP-2025-00001', $employee['employee_number']);
        // Une seule personne, deux dossiers (§3.4).
        $this->assertSame(1, $this->owner()->table('people')->count());
        $this->assertSame(2, $this->owner()->table('employees')->count());
        // Aucune donnée sensible sans l'habilitation.
        $this->assertArrayNotHasKey('birth_date', $employee);
        // Et chaque institution ne voit que ses dossiers (T02).
        $this->asToken($cousp)->getJson('/api/v1/employees')->assertOk()->assertJsonPath('meta.total', 1);
        $this->asToken($this->token)->getJson("/api/v1/employees/{$employee['id']}")->assertNotFound();
    }

    public function test_status_changes_are_historised(): void
    {
        $employee = $this->hire();
        $situation = $this->make('reference-values', ['domain' => 'administrative_situation', 'code' => 'DETACH', 'label' => ['fr' => 'Détachement', 'en' => 'Secondment']]);
        $this->asToken($this->token)->postJson("/api/v1/employees/{$employee['id']}/status", [
            'lifecycle_status' => 'suspended', 'effective_date' => '2025-06-01', 'reason' => 'Mesure conservatoire',
            'administrative_situation_id' => $situation['id'],
        ])->assertOk()->assertJsonPath('data.lifecycle_status', 'suspended')
            ->assertJsonPath('data.administrative_situation.code', 'DETACH')
            ->assertJsonCount(2, 'data.status_history')
            ->assertJsonPath('data.status_history.1.end_date', '2025-05-31');

        $this->asToken($this->token)->postJson("/api/v1/employees/{$employee['id']}/status", [
            'lifecycle_status' => 'active', 'effective_date' => '2025-05-01',
        ])->assertStatus(422)->assertJsonPath('error.code', 'date_before_current_status');
    }

    public function test_contacts_and_self_service_portal(): void
    {
        $employee = $this->hire();
        $contact = $this->make("employees/{$employee['id']}/contacts", ['contact_type' => 'address', 'value' => 'Av. de la Justice, Gombe']);
        $this->asToken($this->token)->deleteJson("/api/v1/employees/{$employee['id']}/contacts/{$contact['id']}")->assertNoContent();

        $agent = $this->createUser('grace@insp.test', [$this->insp]);
        $this->asToken($this->token)->putJson("/api/v1/employees/{$employee['id']}/account", ['user_id' => $agent])
            ->assertOk()->assertJsonPath('data.account.email', 'grace@insp.test');

        $mine = $this->asToken($this->login('grace@insp.test'))->getJson('/api/v1/me/employee')->assertOk();
        $mine->assertJsonPath('data.employee_number', 'INSP-2024-00001')->assertJsonPath('data.birth_date', '1985-04-12');
        // Pas d'accès aux autres dossiers sans permission.
        $this->getJson('/api/v1/employees')->assertForbidden();
    }

    public function test_sensitive_view_is_audited_and_settings_are_versioned(): void
    {
        $employee = $this->hire();
        $this->asToken($this->token)->getJson("/api/v1/employees/{$employee['id']}")->assertOk();
        $this->assertTrue(DB::connection('pgsql_owner')->table('audit_logs')
            ->where('entity_type', 'employees')->where('action', 'view')->where('is_sensitive', true)->exists());

        $this->asToken($this->token)->putJson('/api/v1/settings/retirement.age_limit', ['value' => 65, 'valid_from' => '2020-01-01'])->assertOk();
        $this->asToken($this->token)->putJson('/api/v1/settings/retirement.age_limit', ['value' => 63, 'valid_from' => '2026-01-01'])->assertOk()
            ->assertJsonPath('data.0.key', 'retirement.age_limit')->assertJsonPath('data.0.value', 63)
            ->assertJsonPath('data.0.history.1.valid_to', '2025-12-31');
    }
}
