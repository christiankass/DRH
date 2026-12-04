<?php

namespace Tests\Feature\Missions;

use Tests\TestCase;

class MissionsTest extends TestCase
{
    private const HR = ['employees.view', 'employees.manage', 'missions.view', 'missions.manage', 'missions.approve', 'settings.manage'];

    private string $insp;

    private string $hr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->insp = $this->createOrganization('INSP');
        $this->createUser('rh@insp.test', [$this->insp], [$this->insp => self::HR]);
        $this->hr = $this->login('rh@insp.test');
        $this->owner()->table('currencies')->insertOrIgnore(['code' => 'USD', 'name' => json_encode(['fr' => 'Dollar américain', 'en' => 'US dollar'])]);
    }

    private function act(string $path, array $body = [], ?string $token = null)
    {
        return $this->asToken($token ?? $this->hr)->postJson("/api/v1/{$path}", $body);
    }

    private function employee(string $name): array
    {
        return $this->act('employees', ['last_name' => $name, 'sex' => 'M', 'hire_date' => '2020-01-01'])->assertCreated()->json('data');
    }

    private function account(string $email, ?string $employeeId, array $permissions = []): string
    {
        $userId = $this->createUser($email, [$this->insp], $permissions ? [$this->insp => $permissions] : []);
        if ($employeeId) {
            $this->owner()->table('user_organizations')->where('user_id', $userId)->update(['employee_id' => $employeeId]);
        }

        return $this->login($email);
    }

    private function mission(string $from, string $to): array
    {
        return $this->act('missions', ['purpose' => 'Investigation de cas de choléra', 'mission_type' => 'domestic',
            'destination_text' => 'Kalemie', 'departure_date' => $from, 'return_date' => $to, 'funding_source' => 'OMS'])->assertCreated()->json('data');
    }

    public function test_mission_lifecycle_from_order_to_closure(): void
    {
        $agent = $this->employee('Mutombo');
        $agentToken = $this->account('mutombo@insp.test', $agent['id']);
        $dgToken = $this->account('dg@insp.test', null, ['missions.view', 'missions.approve']);
        $from = now()->subDays(3)->toDateString();
        $to = now()->subDay()->toDateString();

        $mission = $this->mission($from, $to);
        $this->assertMatchesRegularExpression('/^OM-\d{4}-00001$/', $mission['reference_number']);
        $this->assertSame(3, $mission['duration_days']);
        $this->act("missions/{$mission['id']}/submit")->assertStatus(409)->assertJsonPath('error.code', 'mission_without_participants');

        // Indemnité saisie sans devise ni paramètre : refus ; la devise par défaut vient du paramètre.
        $participant = ['mission_id' => $mission['id'], 'employee_id' => $agent['id'], 'role' => 'Épidémiologiste', 'daily_allowance' => 50, 'allowance_days' => 3];
        $this->act('mission-participants', $participant)->assertStatus(422)->assertJsonPath('error.code', 'currency_required');
        $this->asToken($this->hr)->putJson('/api/v1/settings/missions.default_per_diem_currency', ['value' => 'USD'])->assertOk();
        $p = $this->act('mission-participants', $participant)->assertCreated()->json('data');
        $this->assertSame('USD', $p['currency']);
        $this->assertEquals(150, $p['allowance_total']);
        $this->act('mission-participants', $participant)->assertStatus(422);

        $this->act("missions/{$mission['id']}/submit")->assertOk()->assertJsonPath('data.status', 'submitted');
        $this->asToken($this->hr)->putJson("/api/v1/missions/{$mission['id']}", ['destination_text' => 'Kindu'])->assertStatus(409);
        // Le demandeur ne valide pas sa propre mission ; le directeur la voit dans sa boîte.
        $this->act("missions/{$mission['id']}/approve")->assertStatus(403)->assertJsonPath('error.code', 'same_requester');
        $this->asToken($dgToken)->getJson('/api/v1/workflow/inbox')->assertOk()
            ->assertJsonPath('data.0.subject_type', 'mission')->assertJsonPath('data.0.reference', $mission['reference_number']);
        $this->act("missions/{$mission['id']}/approve", [], $dgToken)->assertOk()->assertJsonPath('data.status', 'approved');

        // Présences : les jours de mission écoulés sont « en mission ».
        $this->assertSame('on_mission', $this->owner()->table('attendance_summaries')->where('employee_id', $agent['id'])->where('work_date', $from)->value('day_status'));

        // Un agent engagé ne peut pas participer à une autre mission sur la même période.
        $other = $this->mission($to, now()->addDays(2)->toDateString());
        $this->act('mission-participants', ['mission_id' => $other['id'], 'employee_id' => $agent['id']])->assertStatus(409)->assertJsonPath('error.code', 'participant_unavailable');

        $this->act("missions/{$mission['id']}/start")->assertOk()->assertJsonPath('data.status', 'in_progress');
        $expense = $this->act('mission-expenses', ['mission_participant_id' => $p['id'], 'expense_category' => 'transport', 'expense_date' => $from,
            'amount' => 80, 'currency' => 'USD', 'description' => 'Billet Kinshasa-Kalemie'])->assertCreated()->json('data');
        $this->act("missions/{$mission['id']}/complete")->assertOk();
        $this->act("missions/{$mission['id']}/close")->assertStatus(409)->assertJsonPath('error.code', 'mission_report_missing');

        // Portail : l'agent voit sa mission et dépose son rapport.
        $this->asToken($agentToken)->getJson('/api/v1/me/missions')->assertOk()->assertJsonCount(1, 'data');
        $this->act("missions/{$mission['id']}/approve", [], $agentToken)->assertStatus(409);
        $report = $this->act("me/missions/{$mission['id']}/reports", ['summary' => '12 cas confirmés, riposte organisée.'], $agentToken)
            ->assertCreated()->json('data.reports.0');
        $this->act("mission-reports/{$report['id']}/accept")->assertOk();
        $this->act("missions/{$mission['id']}/close")->assertStatus(409)->assertJsonPath('error.code', 'expenses_pending');
        $this->act("mission-expenses/{$expense['id']}/accept")->assertOk()->assertJsonPath('data.status', 'accepted');
        $closed = $this->act("missions/{$mission['id']}/close")->assertOk()->json('data');
        $this->assertSame('closed', $closed['status']);
        $this->assertEquals([['currency' => 'USD', 'amount' => 80]], $closed['participants'][0]['expenses_accepted']);
        $this->asToken($this->hr)->deleteJson("/api/v1/missions/{$mission['id']}")->assertStatus(409);
    }

    public function test_send_back_returns_to_draft_and_expenses_need_an_approved_mission(): void
    {
        $agent = $this->employee('Kabila');
        $dgToken = $this->account('dg@insp.test', null, ['missions.view', 'missions.approve']);
        $mission = $this->mission(now()->addDays(10)->toDateString(), now()->addDays(12)->toDateString());
        $p = $this->act('mission-participants', ['mission_id' => $mission['id'], 'employee_id' => $agent['id']])->assertCreated()->json('data');
        $this->act('mission-expenses', ['mission_participant_id' => $p['id'], 'expense_category' => 'meals', 'amount' => 10, 'currency' => 'CDF'])
            ->assertStatus(409)->assertJsonPath('error.code', 'mission_not_approved');
        $this->act("missions/{$mission['id']}/submit")->assertOk();
        $this->act("missions/{$mission['id']}/send-back", [], $dgToken)->assertStatus(422);
        $this->act("missions/{$mission['id']}/send-back", ['comment' => 'Préciser le budget'], $dgToken)->assertOk()->assertJsonPath('data.status', 'draft');
        $this->act("missions/{$mission['id']}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');

        $this->createUser('lecteur@insp.test', [$this->insp], [$this->insp => ['employees.view']]);
        $this->asToken($this->login('lecteur@insp.test'))->getJson('/api/v1/missions')->assertForbidden();
    }
}
