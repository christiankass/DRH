<?php

namespace Tests\Feature\Exits;

use Tests\TestCase;

class ExitsTest extends TestCase
{
    private const HR = ['organizations.manage', 'organizations.view', 'employees.view', 'employees.manage', 'exits.view', 'exits.manage', 'settings.manage'];

    private string $insp;

    private string $hr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->insp = $this->createOrganization('INSP');
        $this->createUser('rh@insp.test', [$this->insp], [$this->insp => self::HR]);
        $this->hr = $this->login('rh@insp.test');
    }

    private function act(string $path, array $body = [])
    {
        return $this->asToken($this->hr)->postJson("/api/v1/{$path}", $body);
    }

    private function employee(string $name, string $birth, array $extra = []): array
    {
        return $this->act('employees', ['last_name' => $name, 'sex' => 'M', 'hire_date' => '2000-03-01', 'birth_date' => $birth] + $extra)->assertCreated()->json('data');
    }

    public function test_retirement_forecast_uses_the_configured_age_limit(): void
    {
        $this->employee('Ancien', now()->subYears(65)->addMonths(3)->toDateString());
        $this->employee('Jeune', '1995-01-01');
        // Sans âge limite paramétré, aucune prévision n'est inventée.
        $this->asToken($this->hr)->getJson('/api/v1/retirement-forecast')->assertOk()->assertJsonPath('meta.age_limit', null)->assertJsonCount(0, 'data');

        $this->asToken($this->hr)->putJson('/api/v1/settings/retirement.age_limit', ['value' => 65])->assertOk();
        $this->asToken($this->hr)->putJson('/api/v1/settings/retirement.notice_months', ['value' => 6])->assertOk();
        $forecast = $this->asToken($this->hr)->getJson('/api/v1/retirement-forecast')->assertOk()->json();
        $this->assertSame(65, $forecast['meta']['age_limit']);
        $this->assertSame(6, $forecast['meta']['months']);
        $this->assertCount(1, $forecast['data']);
        $this->assertTrue($forecast['data'][0]['within_notice']);
        $this->assertFalse($forecast['data'][0]['overdue']);
        $this->asToken($this->hr)->getJson('/api/v1/retirement-forecast?months=480')->assertStatus(422);
    }

    public function test_exit_takes_effect_on_validation_and_closes_the_career(): void
    {
        $type = $this->act('org-unit-types', ['code' => 'SVC', 'name' => ['fr' => 'Service'], 'hierarchy_level' => 1])->json('data');
        $lab = $this->act('departments', ['code' => 'LAB', 'name' => ['fr' => 'Laboratoire'], 'org_unit_type_id' => $type['id'], 'valid_from' => '2000-01-01'])->json('data');
        $agent = $this->employee('Retraité', '1960-02-10', ['department_id' => $lab['id']]);
        $today = now()->toDateString();

        $exit = $this->act('employee-exits', ['employee_id' => $agent['id'], 'exit_type' => 'retirement', 'effective_date' => $today,
            'decision_reference' => 'ARR-2026-14', 'pension_body' => 'CNSSAP'])->assertCreated()->json('data');
        $this->assertSame('initiated', $exit['status']);
        $this->assertSame('age', $exit['retirement_basis']);
        $this->assertSame('CNSSAP', $exit['pension_body']);
        $this->assertGreaterThan(26, $exit['service_years']);
        $this->act('employee-exits', ['employee_id' => $agent['id'], 'exit_type' => 'resignation', 'effective_date' => $today])
            ->assertStatus(409)->assertJsonPath('error.code', 'exit_exists');
        $this->act('employee-exits', ['employee_id' => $agent['id'], 'exit_type' => 'resignation', 'notice_date' => $today, 'effective_date' => '2026-01-01'])
            ->assertStatus(422);

        $validated = $this->act("employee-exits/{$exit['id']}/validate")->assertOk()->json('data');
        $this->assertTrue($validated['is_effective']);
        $this->assertSame('exited', $this->owner()->table('employees')->where('id', $agent['id'])->value('lifecycle_status'));
        $this->assertSame($today, $this->owner()->table('employee_assignments')->where('employee_id', $agent['id'])->value('end_date'));
        $this->act("employee-exits/{$exit['id']}/cancel")->assertStatus(409)->assertJsonPath('error.code', 'exit_already_effective');
        $this->act("employee-exits/{$exit['id']}/settle")->assertOk()->assertJsonPath('data.status', 'settled');
        $this->act("employee-exits/{$exit['id']}/archive")->assertOk()->assertJsonPath('data.status', 'archived');
        $this->asToken($this->hr)->deleteJson("/api/v1/employee-exits/{$exit['id']}")->assertStatus(409);
        $this->act('employee-exits', ['employee_id' => $agent['id'], 'exit_type' => 'other', 'effective_date' => $today])
            ->assertStatus(409)->assertJsonPath('error.code', 'employee_already_exited');
    }

    public function test_future_exit_is_applied_by_the_daily_command(): void
    {
        $agent = $this->employee('Démission', '1990-05-05');
        $exit = $this->act('employee-exits', ['employee_id' => $agent['id'], 'exit_type' => 'resignation', 'notice_date' => now()->toDateString(),
            'effective_date' => now()->addMonth()->toDateString()])->assertCreated()->json('data');
        $this->assertNull($exit['retirement']);
        $this->act("employee-exits/{$exit['id']}/validate")->assertOk()->assertJsonPath('data.is_effective', false);

        $this->owner()->table('employee_exits')->where('id', $exit['id'])->update(['effective_date' => now()->toDateString()]);
        $this->artisan('sigrh:apply-exits')->expectsOutputToContain('1 départ')->assertSuccessful();
        $this->assertSame('exited', $this->owner()->table('employees')->where('id', $agent['id'])->value('lifecycle_status'));

        $this->createUser('chef@insp.test', [$this->insp], [$this->insp => ['employees.view']]);
        $this->asToken($this->login('chef@insp.test'))->getJson('/api/v1/employee-exits')->assertForbidden();
    }
}
