<?php

namespace Tests\Feature\Discipline;

use Illuminate\Support\Str;
use Tests\TestCase;

class DisciplineTest extends TestCase
{
    private string $insp;

    private string $hr;

    private array $ref = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->insp = $this->createOrganization('INSP');
        $this->createUser('rh@insp.test', [$this->insp], [$this->insp => ['employees.view', 'employees.manage', 'discipline.view', 'discipline.manage']], $this->mfaAttributes());
        $this->hr = $this->login('rh@insp.test');
        $this->ref['agent'] = $this->asToken($this->hr)->postJson('/api/v1/employees', ['last_name' => 'Agent', 'sex' => 'F', 'hire_date' => '2020-01-01'])->assertCreated()->json('data');
        foreach (['sanction_type' => 'BLAME', 'award_type' => 'MERITE'] as $domain => $code) {
            $this->ref[$domain] = (string) Str::uuid7();
            $this->owner()->table('reference_values')->insert(['id' => $this->ref[$domain], 'organization_id' => $this->insp, 'domain' => $domain, 'code' => $code,
                'label' => json_encode(['fr' => $code === 'BLAME' ? 'Blâme' : 'Médaille du mérite', 'en' => $code === 'BLAME' ? 'Reprimand' : 'Merit medal'])]);
        }
    }

    private function act(string $path, array $body = [])
    {
        return $this->asToken($this->hr)->postJson("/api/v1/{$path}", $body);
    }

    public function test_procedure_requires_hearing_before_sanction_and_views_are_logged(): void
    {
        $case = $this->act('disciplinary-cases', ['employee_id' => $this->ref['agent']['id'], 'case_type' => 'procedure',
            'facts' => 'Absences répétées non justifiées', 'facts_date' => '2026-10-01'])->assertCreated()->json('data');
        $this->assertMatchesRegularExpression('/^DISC-\d{4}-00001$/', $case['case_number']);
        $decision = ['sanction_type_id' => $this->ref['sanction_type'], 'decision_reference' => 'DEC-12', 'decision_date' => now()->toDateString(), 'authority' => 'Directeur général'];
        $this->act("disciplinary-cases/{$case['id']}/decisions", $decision)->assertStatus(409)->assertJsonPath('error.code', 'hearing_required');
        $this->act("disciplinary-cases/{$case['id']}/hearing", ['hearing_date' => '2026-10-15'])->assertOk()->assertJsonPath('data.status', 'hearing');
        $this->act("disciplinary-cases/{$case['id']}/decisions", $decision)->assertStatus(409);
        $this->act("disciplinary-cases/{$case['id']}/deliberate", ['employee_defense' => 'Raisons de santé'])->assertOk();
        $decided = $this->act("disciplinary-cases/{$case['id']}/decisions", $decision)->assertCreated()->json('data');
        $this->assertSame('decided', $decided['status']);
        $this->assertSame('Blâme', $decided['sanction']);
        $this->act("disciplinary-cases/{$case['id']}/close")->assertOk()->assertJsonPath('data.status', 'closed');
        $this->asToken($this->hr)->deleteJson("/api/v1/disciplinary-cases/{$case['id']}")->assertStatus(409);

        // Consultation journalisée comme donnée sensible.
        $this->asToken($this->hr)->getJson("/api/v1/disciplinary-cases/{$case['id']}")->assertOk();
        $this->assertTrue($this->owner()->table('audit_logs')->where('entity_id', $case['id'])->where('action', 'view')->exists());

        // Un avertissement peut être décidé directement ; distinctions.
        $warning = $this->act('disciplinary-cases', ['employee_id' => $this->ref['agent']['id'], 'case_type' => 'warning', 'facts' => 'Retard'])->json('data');
        $this->act("disciplinary-cases/{$warning['id']}/decisions", $decision)->assertCreated();
        $this->act('awards', ['employee_id' => $this->ref['agent']['id'], 'award_type_id' => $this->ref['award_type'], 'award_date' => '2026-06-30',
            'reason' => 'Riposte Ebola'])->assertCreated()->assertJsonPath('data.award_type.name_display', 'Médaille du mérite');
        $this->act('awards', ['employee_id' => $this->ref['agent']['id'], 'award_type_id' => $this->ref['sanction_type'], 'award_date' => '2026-06-30'])->assertStatus(422);
    }

    public function test_discipline_requires_permission_and_mfa(): void
    {
        $this->createUser('chef@insp.test', [$this->insp], [$this->insp => ['employees.view']]);
        $this->asToken($this->login('chef@insp.test'))->getJson('/api/v1/disciplinary-cases')->assertForbidden();
        $this->createUser('rh2@insp.test', [$this->insp], [$this->insp => ['discipline.view']]);
        $this->asToken($this->login('rh2@insp.test'))->getJson('/api/v1/disciplinary-cases')->assertForbidden();
    }
}
