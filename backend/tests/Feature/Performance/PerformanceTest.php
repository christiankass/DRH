<?php

namespace Tests\Feature\Performance;

use Tests\TestCase;

class PerformanceTest extends TestCase
{
    private string $insp;

    private string $hr;

    private string $agent;

    private array $ref = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->insp = $this->createOrganization('INSP');
        $this->createUser('rh@insp.test', [$this->insp], [$this->insp => ['organizations.view', 'organizations.manage', 'employees.view', 'employees.manage',
            'performance.view', 'performance.manage']]);
        $this->createUser('agent@insp.test', [$this->insp], [$this->insp => []]);
        $this->hr = $this->login('rh@insp.test');
        $this->agent = $this->login('agent@insp.test');
        $type = $this->make('org-unit-types', ['code' => 'SVC', 'name' => ['fr' => 'Service'], 'hierarchy_level' => 1]);
        $this->ref['lab'] = $this->make('departments', ['code' => 'LAB', 'name' => ['fr' => 'Laboratoire'], 'org_unit_type_id' => $type['id'], 'valid_from' => '2020-01-01']);
        $this->ref['chef'] = $this->make('employees', ['last_name' => 'Chef', 'sex' => 'M', 'hire_date' => '2015-01-01', 'department_id' => $this->ref['lab']['id']]);
        $this->ref['agent'] = $this->make('employees', ['last_name' => 'Agent', 'sex' => 'F', 'hire_date' => '2020-01-01', 'department_id' => $this->ref['lab']['id']]);
        $this->link('rh@insp.test', $this->ref['chef']['id']);
        $this->link('agent@insp.test', $this->ref['agent']['id']);
    }

    private function link(string $email, string $employeeId): void
    {
        $userId = $this->owner()->table('users')->where('email', $email)->value('id');
        $this->owner()->table('user_organizations')->where('user_id', $userId)->where('organization_id', $this->insp)->update(['employee_id' => $employeeId]);
    }

    private function make(string $path, array $body, ?string $token = null): array
    {
        return $this->asToken($token ?? $this->hr)->postJson("/api/v1/{$path}", $body)->assertCreated()->json('data');
    }

    private function act(string $path, array $body = [], ?string $token = null, string $method = 'POST')
    {
        return $this->asToken($token ?? $this->hr)->json($method, "/api/v1/{$path}", $body);
    }

    public function test_cycle_objectives_weighted_review_and_employee_response(): void
    {
        $this->act('performance-cycles', ['code' => 'X', 'name' => ['fr' => 'X'], 'period_start' => '2026-01-01', 'period_end' => '2026-12-31',
            'rating_bands' => 'TB;16'])->assertStatus(422)->assertJsonPath('error.code', 'invalid_rating_band');
        $cycle = $this->make('performance-cycles', ['code' => 'EVAL-2026', 'name' => ['fr' => 'Évaluation 2026', 'en' => '2026 review'],
            'period_start' => '2026-01-01', 'period_end' => '2026-12-31', 'rating_scale_max' => 20,
            'rating_bands' => "TB;16;Très bien;Very good\nB;12;Bien;Good\nI;0;Insuffisant;Insufficient"]);
        $this->assertSame(20.0, (float) $cycle['rating_scale_max']);
        $crit = $this->make('performance-criteria', ['code' => 'QUAL', 'name' => ['fr' => 'Qualité du travail'], 'default_weight' => 1]);
        $obj = $this->make('performance-objectives', ['performance_cycle_id' => $cycle['id'], 'employee_id' => $this->ref['agent']['id'],
            'title' => 'Analyser 500 échantillons', 'indicator' => 'Échantillons analysés', 'target_value' => '500', 'weight' => 3]);
        $this->act('performance-objectives', ['performance_cycle_id' => $cycle['id'], 'employee_id' => $this->ref['agent']['id'],
            'department_id' => $this->ref['lab']['id'], 'title' => 'X'])->assertStatus(422);
        $this->act("performance-objectives/{$obj['id']}/agree")->assertOk()->assertJsonPath('data.status', 'agreed');

        // Les évaluations ne s'ouvrent qu'une fois la campagne lancée.
        $this->act('performance-reviews', ['performance_cycle_id' => $cycle['id'], 'employee_id' => $this->ref['agent']['id'], 'review_type' => 'supervisor'])
            ->assertStatus(409)->assertJsonPath('error.code', 'cycle_not_open');
        $this->act("performance-cycles/{$cycle['id']}/start")->assertOk();
        // On ne s'évalue pas soi-même comme supérieur.
        $this->act('performance-reviews', ['performance_cycle_id' => $cycle['id'], 'employee_id' => $this->ref['chef']['id'], 'review_type' => 'supervisor'])
            ->assertStatus(403)->assertJsonPath('error.code', 'same_requester');
        $review = $this->make('performance-reviews', ['performance_cycle_id' => $cycle['id'], 'employee_id' => $this->ref['agent']['id'], 'review_type' => 'supervisor']);
        $this->assertSame($this->ref['chef']['id'], $review['reviewer_employee_id']);
        $items = $this->asToken($this->hr)->getJson("/api/v1/performance-reviews/{$review['id']}")->json('data.items');
        $this->assertSame(['criterion', 'objective'], array_column($items, 'kind'));
        $this->act("performance-reviews/{$review['id']}/submit")->assertStatus(422)->assertJsonPath('error.code', 'review_without_scores');
        $this->act("performance-reviews/{$review['id']}/scores", ["score_criterion_{$crit['id']}" => 25], method: 'PUT')->assertStatus(422);

        // Moyenne pondérée : (14 × 1 + 18 × 3) / 4 = 17 → « TB ».
        $scored = $this->act("performance-reviews/{$review['id']}/scores", ["score_criterion_{$crit['id']}" => 14, "score_objective_{$obj['id']}" => 18,
            'strengths' => 'Rigueur'], method: 'PUT')->assertOk()->json('data');
        $this->assertEquals(17, $scored['overall_score']);
        $this->assertSame('TB', $scored['overall_rating_code']);
        $this->assertSame('Très bien', $scored['overall_rating']);

        // Invisible pour l'agent tant qu'elle n'est pas transmise ; contestation motivée.
        $this->asToken($this->agent)->getJson('/api/v1/me/performance-reviews')->assertOk()->assertJsonCount(0, 'data');
        $this->act("performance-reviews/{$review['id']}/submit")->assertOk()->assertJsonPath('data.status', 'submitted');
        $this->asToken($this->agent, locale: 'en')->getJson("/api/v1/me/performance-reviews/{$review['id']}")->assertOk()->assertJsonPath('data.overall_rating', 'Very good');
        $this->act("me/performance-reviews/{$review['id']}/contest", [], $this->agent)->assertStatus(422);
        $this->act("me/performance-reviews/{$review['id']}/contest", ['employee_comment' => 'Objectif atteint à 100 %'], $this->agent)
            ->assertOk()->assertJsonPath('data.status', 'contested');
        $this->act("performance-reviews/{$review['id']}/finalize")->assertOk()->assertJsonPath('data.status', 'final');
        $this->act("performance-reviews/{$review['id']}/scores", ["score_criterion_{$crit['id']}" => 10], method: 'PUT')->assertStatus(409);

        // Auto-évaluation par l'agent depuis son portail.
        $self = $this->make('me/performance-reviews', ['performance_cycle_id' => $cycle['id']], $this->agent);
        $this->act("me/performance-reviews/{$self['id']}/scores", ["score_criterion_{$crit['id']}" => 15], $this->agent, 'PUT')->assertOk();
        $this->act("me/performance-reviews/{$self['id']}/submit", [], $this->agent)->assertOk()->assertJsonPath('data.status', 'final');
        $this->asToken($this->agent)->getJson('/api/v1/performance-reviews')->assertForbidden();
    }
}
