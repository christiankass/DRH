<?php

namespace Tests\Feature\Career;

use Tests\TestCase;

class CareerTest extends TestCase
{
    private string $insp;

    private string $token;

    private array $ref;

    protected function setUp(): void
    {
        parent::setUp();
        $this->insp = $this->createOrganization('INSP');
        $this->createUser('rh@insp.test', [$this->insp], [$this->insp => ['organizations.manage', 'organizations.view', 'employees.view', 'employees.manage',
            'contracts.view', 'contracts.manage', 'careers.view', 'careers.manage', 'careers.approve']]);
        $this->token = $this->login('rh@insp.test');
        $type = $this->make('org-unit-types', ['code' => 'SVC', 'name' => ['fr' => 'Service'], 'hierarchy_level' => 1]);
        $this->ref = [
            'lab' => $this->make('departments', ['code' => 'LAB', 'name' => ['fr' => 'Laboratoire'], 'org_unit_type_id' => $type['id'], 'valid_from' => '2020-01-01']),
            'epi' => $this->make('departments', ['code' => 'EPI', 'name' => ['fr' => 'Épidémiologie'], 'org_unit_type_id' => $type['id'], 'valid_from' => '2020-01-01']),
            'g1' => $this->make('job-grades', ['code' => 'G1', 'name' => ['fr' => 'Grade 1'], 'rank_order' => 1]),
            'g2' => $this->make('job-grades', ['code' => 'G2', 'name' => ['fr' => 'Grade 2'], 'rank_order' => 2]),
            'cdd' => $this->make('contract-types', ['code' => 'CDD', 'name' => ['fr' => 'Contrat à durée déterminée', 'en' => 'Fixed-term contract'], 'has_end_date' => true]),
        ];
        $this->ref['employee'] = $this->make('employees', ['last_name' => 'Kabila', 'sex' => 'M', 'hire_date' => '2022-01-01',
            'department_id' => $this->ref['lab']['id'], 'job_grade_id' => $this->ref['g1']['id'], 'grade_step' => 1]);
    }

    private function make(string $path, array $body): array
    {
        return $this->asToken($this->token)->postJson("/api/v1/{$path}", $body)->assertCreated()->json('data');
    }

    public function test_contract_lifecycle_and_renewal(): void
    {
        $employeeId = $this->ref['employee']['id'];
        $this->asToken($this->token)->postJson('/api/v1/contracts', ['employee_id' => $employeeId, 'contract_type_id' => $this->ref['cdd']['id'],
            'reference_number' => 'C-2022-001', 'start_date' => '2022-01-01'])->assertStatus(422)->assertJsonPath('error.code', 'contract_end_required');

        $contract = $this->make('contracts', ['employee_id' => $employeeId, 'contract_type_id' => $this->ref['cdd']['id'],
            'reference_number' => 'C-2022-001', 'start_date' => '2022-01-01', 'end_date' => '2023-12-31']);
        $this->assertSame('draft', $contract['status']);
        $this->asToken($this->token)->postJson("/api/v1/contracts/{$contract['id']}/submit")->assertOk()->assertJsonPath('data.status', 'pending_approval');
        $this->asToken($this->token)->postJson("/api/v1/contracts/{$contract['id']}/approve")->assertOk()->assertJsonPath('data.status', 'active');
        // Un contrat validé n'est plus modifiable ni supprimable (RG004).
        $this->asToken($this->token)->patchJson("/api/v1/contracts/{$contract['id']}", ['end_date' => '2024-12-31'])->assertStatus(409)->assertJsonPath('error.code', 'locked');
        $this->asToken($this->token)->deleteJson("/api/v1/contracts/{$contract['id']}")->assertStatus(409);

        // Un deuxième contrat qui chevauche ne peut pas être validé.
        $overlap = $this->make('contracts', ['employee_id' => $employeeId, 'contract_type_id' => $this->ref['cdd']['id'],
            'reference_number' => 'C-2023-009', 'start_date' => '2023-06-01', 'end_date' => '2024-05-31']);
        $this->asToken($this->token)->postJson("/api/v1/contracts/{$overlap['id']}/approve")->assertStatus(409)->assertJsonPath('error.code', 'period_overlap');

        $renewal = $this->asToken($this->token)->postJson("/api/v1/contracts/{$contract['id']}/renew", ['reference_number' => 'C-2024-001', 'end_date' => '2025-12-31'])
            ->assertCreated()->json('data');
        $this->assertSame('2024-01-01', $renewal['start_date']);
        $this->asToken($this->token)->postJson("/api/v1/contracts/{$renewal['id']}/approve")->assertOk();
        $this->asToken($this->token)->getJson("/api/v1/contracts/{$contract['id']}")->assertJsonPath('data.status', 'ended')->assertJsonPath('data.end_date', '2023-12-31');
        $this->asToken($this->token)->getJson("/api/v1/employees/{$employeeId}")->assertJsonPath('data.current_contract.reference_number', 'C-2024-001');
    }

    public function test_transfer_and_promotion_keep_history(): void
    {
        $employeeId = $this->ref['employee']['id'];
        $transfer = $this->make('career-events', ['employee_id' => $employeeId, 'event_type' => 'transfer', 'effective_date' => '2024-03-01',
            'to_department_id' => $this->ref['epi']['id'], 'decision_reference' => 'DEC-2024-17']);
        $this->asToken($this->token)->postJson("/api/v1/career-events/{$transfer['id']}/submit")->assertOk();
        $applied = $this->asToken($this->token)->postJson("/api/v1/career-events/{$transfer['id']}/approve")->assertOk();
        $applied->assertJsonPath('data.status', 'applied')->assertJsonPath('data.from_values.department_id', $this->ref['lab']['id']);

        $promotion = $this->make('career-events', ['employee_id' => $employeeId, 'event_type' => 'promotion', 'effective_date' => '2025-01-01',
            'to_job_grade_id' => $this->ref['g2']['id'], 'to_step' => 1]);
        $this->asToken($this->token)->postJson("/api/v1/career-events/{$promotion['id']}/approve")->assertOk();
        $step = $this->make('career-events', ['employee_id' => $employeeId, 'event_type' => 'step_advancement', 'effective_date' => '2026-01-01']);
        $this->asToken($this->token)->postJson("/api/v1/career-events/{$step['id']}/approve")->assertOk();

        $history = $this->asToken($this->token)->getJson("/api/v1/employees/{$employeeId}/career")->assertOk();
        $history->assertJsonCount(2, 'data.assignments')->assertJsonPath('data.assignments.0.department.code', 'EPI')
            ->assertJsonPath('data.assignments.1.end_date', '2024-02-29')
            ->assertJsonCount(3, 'data.grades')->assertJsonPath('data.grades.0.step', 2)->assertJsonPath('data.grades.0.grade.code', 'G2');
        $this->asToken($this->token)->getJson("/api/v1/employees/{$employeeId}")->assertJsonPath('data.current_assignment.department.code', 'EPI');

        // Un acte appliqué n'est plus modifiable.
        $this->asToken($this->token)->patchJson("/api/v1/career-events/{$transfer['id']}", ['comment' => 'x'])->assertStatus(409);
    }

    public function test_approval_requires_authority(): void
    {
        $this->createUser('gest@insp.test', [$this->insp], [$this->insp => ['careers.view', 'careers.manage']]);
        $token = $this->login('gest@insp.test');
        $event = $this->asToken($token)->postJson('/api/v1/career-events', ['employee_id' => $this->ref['employee']['id'], 'event_type' => 'transfer',
            'effective_date' => '2024-03-01', 'to_department_id' => $this->ref['epi']['id']])->assertCreated()->json('data');
        $this->asToken($token)->postJson("/api/v1/career-events/{$event['id']}/approve")->assertForbidden();
    }
}
