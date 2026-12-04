<?php

namespace Tests\Feature\Leave;

use Tests\TestCase;

class LeaveTest extends TestCase
{
    private const HR = ['organizations.manage', 'organizations.view', 'employees.view', 'employees.manage', 'settings.manage',
        'attendance.view', 'attendance.manage', 'attendance.adjust', 'leave.view', 'leave.manage'];

    private string $insp;

    private string $hr;

    private array $type;

    protected function setUp(): void
    {
        parent::setUp();
        $this->insp = $this->createOrganization('INSP');
        $this->createUser('rh@insp.test', [$this->insp], [$this->insp => self::HR]);
        $this->hr = $this->login('rh@insp.test');
        $this->type = $this->make('leave-types', ['code' => 'ANN', 'name' => ['fr' => 'Congé annuel', 'en' => 'Annual leave'], 'category' => 'annual',
            'accrual_method' => 'annual_grant', 'entitlement_days' => 30, 'max_carry_over_days' => 10]);
    }

    private function make(string $path, array $body, ?string $token = null): array
    {
        return $this->asToken($token ?? $this->hr)->postJson("/api/v1/{$path}", $body)->assertCreated()->json('data');
    }

    private function employee(string $name, array $extra = []): array
    {
        return $this->make('employees', ['last_name' => $name, 'sex' => 'F', 'hire_date' => '2020-01-01'] + $extra);
    }

    /** Compte rattaché à un dossier agent, avec d'éventuelles permissions. */
    private function account(string $email, ?string $employeeId, array $permissions = []): array
    {
        $userId = $this->createUser($email, [$this->insp], $permissions ? [$this->insp => $permissions] : []);
        if ($employeeId) {
            $this->owner()->table('user_organizations')->where('user_id', $userId)->update(['employee_id' => $employeeId]);
        }

        return [$userId, $this->login($email)];
    }

    public function test_two_step_workflow_supervisor_then_authority_debits_and_recredits_the_balance(): void
    {
        $type = $this->make('org-unit-types', ['code' => 'SVC', 'name' => ['fr' => 'Service'], 'hierarchy_level' => 1]);
        $lab = $this->make('departments', ['code' => 'LAB', 'name' => ['fr' => 'Laboratoire'], 'org_unit_type_id' => $type['id'], 'valid_from' => '2020-01-01']);
        $chief = $this->employee('Chef', ['department_id' => $lab['id']]);
        $agent = $this->employee('Agent', ['department_id' => $lab['id'], 'supervisor_employee_id' => $chief['id']]);
        [, $agentToken] = $this->account('agent@insp.test', $agent['id']);
        [, $chiefToken] = $this->account('chef@insp.test', $chief['id']);
        [$dgId, $dgToken] = $this->account('dg@insp.test', null, ['organizations.view']);
        $dgRole = $this->owner()->table('user_role_assignments')->where('user_id', $dgId)->value('role_id');

        $workflow = $this->make('workflow-definitions', ['code' => 'CONGE', 'subject_type' => 'leave_request', 'name' => ['fr' => 'Circuit des congés']]);
        $this->make('workflow-steps', ['workflow_definition_id' => $workflow['id'], 'step_order' => 1, 'name' => ['fr' => 'Avis du chef'], 'approver_type' => 'supervisor', 'action_kind' => 'opinion']);
        $this->make('workflow-steps', ['workflow_definition_id' => $workflow['id'], 'step_order' => 2, 'name' => ['fr' => 'Décision'], 'approver_type' => 'role', 'approver_role_id' => $dgRole]);
        $this->make('public-holidays', ['holiday_date' => '2027-01-05', 'name' => ['fr' => 'Jour férié de test']]);

        $this->asToken($this->hr)->postJson('/api/v1/leave-balances/grant', ['leave_type_id' => $this->type['id'], 'leave_year' => 2027])
            ->assertOk()->assertJsonPath('data.employees', 2);
        // Attribution idempotente.
        $this->asToken($this->hr)->postJson('/api/v1/leave-balances/grant', ['leave_type_id' => $this->type['id'], 'leave_year' => 2027])->assertJsonPath('data.employees', 0);

        // Du lundi 4 au vendredi 15 janvier 2027 : 10 jours ouvrables, moins un férié.
        $created = $this->make('me/leave-requests', ['leave_type_id' => $this->type['id'], 'start_date' => '2027-01-04', 'end_date' => '2027-01-15',
            'reason' => 'Congé annuel'], $agentToken);
        $this->assertSame(['in_review', 9], [$created['status'], (int) $created['days_requested']]);
        $id = $created['id'];

        $this->asToken($agentToken)->postJson("/api/v1/leave-requests/{$id}/approve")->assertStatus(403);
        $this->asToken($dgToken)->postJson("/api/v1/leave-requests/{$id}/approve")->assertStatus(403)->assertJsonPath('error.code', 'forbidden');
        $this->asToken($chiefToken)->getJson('/api/v1/workflow/inbox')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.step.action_kind', 'opinion');
        $this->asToken($chiefToken)->postJson("/api/v1/leave-requests/{$id}/approve", ['comment' => 'Avis favorable'])->assertOk()->assertJsonPath('data.status', 'in_review');
        $this->asToken($dgToken)->getJson('/api/v1/workflow/inbox')->assertJsonCount(1, 'data');
        $this->asToken($dgToken)->postJson("/api/v1/leave-requests/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'approved')
            ->assertJsonCount(2, 'data.workflow.actions');

        $mine = $this->asToken($agentToken)->getJson('/api/v1/me/leave?year=2027')->assertOk();
        $mine->assertJsonPath('data.balances.0.balance_days', 21)->assertJsonPath('data.balances.0.taken_days', 9);

        // Annulation avant le départ : le solde est recrédité par un mouvement inverse.
        $this->asToken($this->hr)->postJson("/api/v1/leave-requests/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->asToken($this->hr)->getJson("/api/v1/leave-balances?employee_id={$agent['id']}&year=2027")->assertJsonPath('data.0.balance_days', 30);
        $this->asToken($this->hr)->getJson("/api/v1/leave-movements?employee_id={$agent['id']}")->assertJsonCount(3, 'data');
    }

    public function test_controls_direct_decision_overlap_and_early_recall(): void
    {
        $agent = $this->employee('Mbuyi');
        [, $agentToken] = $this->account('agent@insp.test', $agent['id']);
        [, $boss] = $this->account('dg@insp.test', null, ['leave.view', 'leave.approve']);
        $this->asToken($this->hr)->postJson('/api/v1/leave-movements', ['employee_id' => $agent['id'], 'leave_type_id' => $this->type['id'],
            'leave_year' => 2026, 'movement_type' => 'grant', 'days' => 12])->assertCreated();

        // Solde insuffisant et type réservé.
        $this->asToken($agentToken)->postJson('/api/v1/me/leave-requests', ['leave_type_id' => $this->type['id'], 'start_date' => '2026-11-02', 'end_date' => '2026-11-30'])
            ->assertStatus(422)->assertJsonValidationErrorFor('days_requested', 'error.errors');
        $paternity = $this->make('leave-types', ['code' => 'PAT', 'name' => ['fr' => 'Congé de paternité'], 'category' => 'paternity', 'eligible_sex' => 'M', 'tracks_balance' => false]);
        $this->asToken($agentToken)->postJson('/api/v1/me/leave-requests', ['leave_type_id' => $paternity['id'], 'start_date' => '2026-11-02', 'end_date' => '2026-11-03'])
            ->assertStatus(422)->assertJsonValidationErrorFor('leave_type_id', 'error.errors');

        // Sans circuit : décision directe par un titulaire de leave.approve ; un rejet exige un motif.
        $leave = $this->make('me/leave-requests', ['leave_type_id' => $this->type['id'], 'start_date' => '2026-11-02', 'end_date' => '2026-11-13'], $agentToken);
        $this->assertSame(['submitted', 10], [$leave['status'], (int) $leave['days_requested']]);
        $this->asToken($boss)->postJson("/api/v1/leave-requests/{$leave['id']}/reject")->assertStatus(422);
        $this->asToken($boss)->getJson('/api/v1/workflow/inbox')->assertJsonCount(1, 'data');
        $this->asToken($boss)->postJson("/api/v1/leave-requests/{$leave['id']}/approve")->assertOk()->assertJsonPath('data.status', 'approved');

        // Chevauchement refusé.
        $other = $this->make('leave-requests', ['employee_id' => $agent['id'], 'leave_type_id' => $this->type['id'], 'start_date' => '2026-11-12', 'end_date' => '2026-11-13']);
        $this->asToken($this->hr)->postJson("/api/v1/leave-requests/{$other['id']}/submit")->assertStatus(409)->assertJsonPath('error.code', 'period_overlap');

        // Les journées de présence passées deviennent « en congé ».
        $day = $this->asToken($this->hr)->getJson("/api/v1/attendance-summaries?employee_id={$agent['id']}&from=2026-11-03&to=2026-11-03")->json('data.0');
        $this->assertSame('on_leave', $day['day_status']);

        // Rappel anticipé : reprise le lundi 9, cinq jours recrédités.
        $this->asToken($this->hr)->postJson("/api/v1/leave-requests/{$leave['id']}/interrupt", ['actual_return_date' => '2026-11-09'])
            ->assertOk()->assertJsonPath('data.status', 'interrupted');
        $this->asToken($this->hr)->getJson("/api/v1/leave-balances?employee_id={$agent['id']}&year=2026")->assertJsonPath('data.0.balance_days', 7);
        $this->asToken($this->hr)->getJson("/api/v1/attendance-summaries?employee_id={$agent['id']}&from=2026-11-10&to=2026-11-10")
            ->assertJsonPath('data.0.day_status', 'absent');
    }

    public function test_year_end_carry_over_is_capped_and_idempotent(): void
    {
        $agent = $this->employee('Kasongo');
        $this->asToken($this->hr)->postJson('/api/v1/leave-balances/grant', ['leave_type_id' => $this->type['id'], 'leave_year' => 2025])->assertOk();
        $this->asToken($this->hr)->postJson('/api/v1/leave-balances/carry-over', ['leave_type_id' => $this->type['id'], 'from_year' => 2025])
            ->assertOk()->assertJsonPath('data.carried', 1)->assertJsonPath('data.expired', 1);
        $this->asToken($this->hr)->postJson('/api/v1/leave-balances/carry-over', ['leave_type_id' => $this->type['id'], 'from_year' => 2025])
            ->assertJsonPath('data.carried', 0);
        $this->asToken($this->hr)->getJson("/api/v1/leave-balances?employee_id={$agent['id']}&year=2026")
            ->assertJsonPath('data.0.carried_over_days', 10)->assertJsonPath('data.0.balance_days', 10);
        $this->asToken($this->hr)->getJson("/api/v1/leave-balances?employee_id={$agent['id']}&year=2025")->assertJsonPath('data.0.balance_days', 0);
        // Ajustement manuel : motif obligatoire ; le registre est en ajout seul.
        $this->asToken($this->hr)->postJson('/api/v1/leave-movements', ['employee_id' => $agent['id'], 'leave_type_id' => $this->type['id'],
            'leave_year' => 2026, 'movement_type' => 'adjustment', 'days' => -2])->assertStatus(422);
    }
}
