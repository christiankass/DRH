<?php

namespace Tests\Feature\Payroll;

use App\Modules\Payroll\Services\Formula;
use App\Modules\Payroll\Services\PayrollEngine;
use Illuminate\Support\Str;
use Tests\TestCase;

class PayrollTest extends TestCase
{
    private string $insp;

    private string $hr;

    /** Préparateur (paramétrage, calcul), second paramétreur, valideurs, clôture. */
    private string $prep;

    private string $param;

    private string $val1;

    private string $val2;

    private array $ref = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->insp = $this->createOrganization('INSP');
        $mfa = $this->mfaAttributes();
        $this->createUser('rh@insp.test', [$this->insp], [$this->insp => ['organizations.view', 'organizations.manage', 'employees.view', 'employees.manage',
            'contracts.view', 'contracts.manage', 'careers.view', 'careers.manage', 'careers.approve', 'attendance.view', 'attendance.adjust', 'settings.manage']]);
        $this->createUser('paie@insp.test', [$this->insp], [$this->insp => ['employees.view', 'payroll.view', 'payroll.prepare', 'payroll.configure',
            'benefits.view', 'benefits.manage']], $mfa);
        $this->createUser('param@insp.test', [$this->insp], [$this->insp => ['payroll.view', 'payroll.configure', 'benefits.view', 'benefits.manage']], $mfa);
        $this->createUser('valid@insp.test', [$this->insp], [$this->insp => ['payroll.view', 'payroll.approve', 'payroll.close']], $mfa);
        $this->createUser('dg@insp.test', [$this->insp], [$this->insp => ['payroll.view', 'payroll.approve', 'payroll.close']], $mfa);
        $this->hr = $this->login('rh@insp.test');
        $this->prep = $this->login('paie@insp.test');
        $this->param = $this->login('param@insp.test');
        $this->val1 = $this->login('valid@insp.test');
        $this->val2 = $this->login('dg@insp.test');

        $this->ref['g1'] = $this->make('job-grades', ['code' => 'G1', 'name' => ['fr' => 'Grade 1'], 'rank_order' => 1]);
        $this->ref['cdi'] = $this->make('contract-types', ['code' => 'CDI', 'name' => ['fr' => 'Contrat à durée indéterminée'], 'has_end_date' => false]);
    }

    private function make(string $path, array $body, ?string $token = null): array
    {
        return $this->asToken($token ?? $this->hr)->postJson("/api/v1/{$path}", $body)->assertCreated()->json('data');
    }

    private function hire(string $name, int $step): array
    {
        $employee = $this->make('employees', ['last_name' => $name, 'sex' => 'F', 'hire_date' => '2020-01-01',
            'job_grade_id' => $this->ref['g1']['id'], 'grade_step' => $step]);
        $contract = $this->make('contracts', ['employee_id' => $employee['id'], 'contract_type_id' => $this->ref['cdi']['id'],
            'reference_number' => "C-{$name}", 'start_date' => '2026-01-01']);
        $this->asToken($this->hr)->postJson("/api/v1/contracts/{$contract['id']}/submit")->assertOk();
        $this->asToken($this->hr)->postJson("/api/v1/contracts/{$contract['id']}/approve")->assertOk()->assertJsonPath('data.status', 'active');

        return $employee;
    }

    private function payComponent(string $code, string $type, array $extra = []): array
    {
        return $this->make('payroll-components', ['code' => $code, 'name' => ['fr' => "Rubrique {$code}", 'en' => "Component {$code}"],
            'component_type' => $type] + $extra, $this->prep);
    }

    /** Règle saisie par le préparateur, validée par le second paramétreur. */
    private function rule(array $component, string $method, int $sequence, array $fields = []): array
    {
        $rule = $this->make('payroll-rules', ['payroll_component_id' => $component['id'], 'calculation_method' => $method,
            'calculation_sequence' => $sequence, 'valid_from' => '2026-01-01'] + $fields, $this->prep);
        $this->asToken($this->param)->postJson("/api/v1/payroll-rules/{$rule['id']}/approve")->assertOk()->assertJsonPath('data.status', 'active');

        return $rule;
    }

    private function configure(): void
    {
        $grid = $this->make('salary-grids', ['code' => 'GRILLE', 'name' => ['fr' => 'Grille de test'], 'currency' => 'CDF', 'valid_from' => '2026-01-01'], $this->prep);
        $this->asToken($this->prep)->postJson("/api/v1/salary-grids/{$grid['id']}/approve")->assertStatus(422);
        foreach ([1 => 500000, 2 => 600000] as $step => $amount) {
            $this->make('salary-scales', ['salary_grid_id' => $grid['id'], 'job_grade_id' => $this->ref['g1']['id'], 'step' => $step, 'base_amount' => $amount], $this->prep);
        }
        $this->asToken($this->prep)->postJson("/api/v1/salary-grids/{$grid['id']}/approve")->assertOk()->assertJsonPath('data.status', 'active');
        $this->make('currency-rates', ['base_currency' => 'USD', 'quote_currency' => 'CDF', 'rate' => 2800, 'rate_date' => '2026-01-01', 'source' => 'Test'], $this->prep);

        $base = $this->payComponent('BASE', 'base_salary', ['is_taxable' => true, 'is_contributory' => true, 'display_order' => 1]);
        $transport = $this->payComponent('TRANSP', 'allowance');
        $bonus = $this->payComponent('PRIME', 'bonus', ['is_taxable' => true]);
        $this->ref['logt'] = $this->payComponent('LOGT', 'allowance', ['is_taxable' => true]);
        $this->ref['exc'] = $this->payComponent('EXC', 'bonus');
        $cnss = $this->payComponent('CNSS', 'employee_contribution');
        $employer = $this->payComponent('CNSS_PAT', 'employer_contribution', ['affects_net' => true]);
        $this->assertFalse($employer['affects_net']);
        $this->assertSame('deductions', $cnss['payslip_section']);
        $tax = $this->payComponent('IPR', 'tax');

        // L'auteur d'une règle ne la valide pas lui-même (RG011).
        $own = $this->make('payroll-rules', ['payroll_component_id' => $base['id'], 'calculation_method' => 'grid_lookup', 'calculation_sequence' => 10,
            'valid_from' => '2026-01-01', 'param_prorate' => true], $this->prep);
        $this->asToken($this->prep)->postJson("/api/v1/payroll-rules/{$own['id']}/approve")->assertStatus(403)->assertJsonPath('error.code', 'same_requester');
        $this->asToken($this->param)->postJson("/api/v1/payroll-rules/{$own['id']}/approve")->assertOk();
        $this->asToken($this->prep)->patchJson("/api/v1/payroll-rules/{$own['id']}", ['param_prorate' => false])->assertStatus(409);

        $this->rule($transport, 'fixed_amount', 20, ['param_amount' => 30000]);
        $this->rule($bonus, 'formula', 30, ['param_expression' => 'BASE * 0.1']);
        $this->rule($cnss, 'percentage', 50, ['param_rate' => 5, 'param_base' => 'CONTRIBUTORY']);
        $this->rule($employer, 'percentage', 50, ['param_rate' => 9, 'param_base' => 'contributory']);
        $this->rule($tax, 'bracket_scale', 60, ['param_base' => 'TAXABLE', 'param_brackets' => "0;100000;0\n100000;;10"]);
    }

    public function test_full_payroll_cycle_from_rules_to_payment(): void
    {
        $this->configure();
        $a = $this->hire('Amisi', 2);
        $b = $this->hire('Bokele', 1);
        $agentId = $this->createUser('amisi@insp.test', [$this->insp]);
        $this->owner()->table('user_organizations')->where('user_id', $agentId)->update(['employee_id' => $a['id']]);
        $this->createUser('bokele@insp.test', [$this->insp]);
        $other = $this->login('bokele@insp.test');

        // Avantage individuel en USD (M10) : validé par une autre personne, converti au taux du jour.
        $housing = $this->make('employee-compensations', ['employee_id' => $a['id'], 'payroll_component_id' => $this->ref['logt']['id'],
            'amount' => 50, 'currency' => 'USD', 'start_date' => '2026-01-01', 'decision_reference' => 'DEC-01'], $this->prep);
        $this->asToken($this->prep)->postJson("/api/v1/employee-compensations/{$housing['id']}/approve")->assertStatus(403);
        $this->asToken($this->param)->postJson("/api/v1/employee-compensations/{$housing['id']}/approve")->assertOk()->assertJsonPath('data.status', 'active');
        $this->asToken($this->prep)->postJson('/api/v1/employee-compensations', ['employee_id' => $a['id'], 'payroll_component_id' => $this->ref['logt']['id'],
            'amount' => 10, 'start_date' => '2026-06-01'])->assertStatus(409)->assertJsonPath('error.code', 'period_overlap');

        $method = $this->make('employee-payment-methods', ['employee_id' => $a['id'], 'method' => 'bank_transfer', 'provider_name' => 'Banque test',
            'account_number' => '0012 3456 7890'], $this->prep);
        $this->assertSame('•••• 7890', $method['account_number_masked']);
        $this->assertArrayNotHasKey('account_number_encrypted', $method);

        // Deux absences injustifiées pour B : son salaire de base est proratisé (19 jours sur 21).
        $this->asToken($this->hr)->postJson('/api/v1/attendance-summaries/consolidate', ['employee_id' => $b['id'], 'from' => '2026-11-02', 'to' => '2026-11-03'])->assertOk();

        $period = $this->make('payroll-periods', ['code' => '2026-11', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'payment_date' => '2026-11-30'], $this->prep);
        $this->asToken($this->prep)->postJson('/api/v1/payroll-periods', ['code' => '2026-11B', 'period_start' => '2026-11-15', 'period_end' => '2026-12-14'])
            ->assertStatus(409)->assertJsonPath('error.code', 'period_overlap');
        $bonus = $this->make('payroll-adjustments', ['employee_id' => $a['id'], 'payroll_component_id' => $this->ref['exc']['id'], 'target_period_id' => $period['id'],
            'adjustment_type' => 'exceptional_bonus', 'amount' => 10000, 'reason' => 'Prime exceptionnelle de test'], $this->prep);
        $this->asToken($this->val1)->postJson("/api/v1/payroll-adjustments/{$bonus['id']}/approve")->assertOk()->assertJsonPath('data.status', 'approved');

        $run = $this->make('payroll-runs', ['payroll_period_id' => $period['id'], 'run_type' => 'regular'], $this->prep);
        $this->asToken($this->prep)->postJson('/api/v1/payroll-runs', ['payroll_period_id' => $period['id'], 'run_type' => 'regular'])
            ->assertStatus(409)->assertJsonPath('error.code', 'run_exists');
        $calc = $this->asToken($this->prep)->postJson("/api/v1/payroll-runs/{$run['id']}/calculate")->assertOk()->assertJsonPath('data.status', 'calculated');
        $calc->assertJsonPath('data.employee_count', 2)->assertJsonPath('data.flagged_count', 1);
        // Recalcul idempotent : mêmes résultats, même empreinte.
        $checksum = $calc->json('data.inputs_checksum');
        $this->asToken($this->prep)->postJson("/api/v1/payroll-runs/{$run['id']}/calculate")->assertJsonPath('data.inputs_checksum', $checksum);

        $items = collect($this->asToken($this->prep)->getJson("/api/v1/payroll-runs/{$run['id']}/items")->assertOk()->json('data'))->keyBy('employee_id');
        // A : base 600 000 + transport 30 000 + prime 60 000 + logement 50 USD x 2 800 + prime exceptionnelle 10 000.
        $itemA = $items[$a['id']];
        $this->assertEquals([840000, 30000, 70000, 740000, 54000], [$itemA['gross_amount'], $itemA['total_employee_contributions'],
            $itemA['total_taxes'], $itemA['net_amount'], $itemA['total_employer_contributions']]);
        $this->assertSame([], $itemA['anomaly_flags']);
        $itemB = $items[$b['id']];
        $this->assertEquals(19, $itemB['worked_days']);
        $this->assertSame(['no_payment_method'], $itemB['anomaly_flags']);

        $slip = $this->asToken($this->prep)->getJson("/api/v1/payroll-run-items/{$itemA['id']}")->assertOk();
        $lines = collect($slip->json('data.lines'))->keyBy('component_code');
        $this->assertEquals(140000, $lines['LOGT']['amount']);
        $this->assertEquals(50, $lines['LOGT']['original_amount']);
        $this->assertSame(1, $lines['IPR']['rule_version']);
        $this->assertSame('employer', $lines['CNSS_PAT']['section']);
        $this->assertEquals(452380.95, collect($this->asToken($this->prep)->getJson("/api/v1/payroll-run-items/{$itemB['id']}")->json('data.lines'))
            ->firstWhere('component_code', 'BASE')['amount']);

        // Deux niveaux de validation, par deux personnes autres que le préparateur.
        $this->asToken($this->hr)->putJson('/api/v1/settings/payroll.approval_levels', ['value' => 2, 'valid_from' => '2026-01-01'])->assertOk();
        $this->asToken($this->prep)->postJson("/api/v1/payroll-runs/{$run['id']}/submit")->assertOk()->assertJsonPath('data.status', 'under_review');
        $this->asToken($this->prep)->postJson("/api/v1/payroll-runs/{$run['id']}/approve")->assertStatus(403);
        $this->asToken($this->val1)->postJson("/api/v1/payroll-runs/{$run['id']}/return")->assertStatus(422);
        $this->asToken($this->val1)->postJson("/api/v1/payroll-runs/{$run['id']}/approve")->assertOk()
            ->assertJsonPath('data.status', 'under_review')->assertJsonPath('data.approvals_done', 1);
        $this->asToken($this->val1)->postJson("/api/v1/payroll-runs/{$run['id']}/approve")->assertStatus(403)->assertJsonPath('error.code', 'same_requester');
        $this->asToken($this->val2)->postJson("/api/v1/payroll-runs/{$run['id']}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->asToken($this->prep)->postJson("/api/v1/payroll-runs/{$run['id']}/calculate")->assertStatus(409);

        // Clôture refusée tant qu'un serveur Edge attendu n'est pas synchronisé (RG016), sauf dérogation.
        $edge = (string) Str::uuid7();
        $this->owner()->table('edge_nodes')->insert(['id' => $edge, 'organization_id' => $this->insp, 'site_id' => $this->createSite($this->insp, 'KIN'),
            'code' => 'EDGE-KIN', 'name' => 'Serveur Kinshasa', 'auth_key_fingerprint' => 'fp-test', 'status' => 'active']);
        $this->asToken($this->val1)->postJson("/api/v1/payroll-runs/{$run['id']}/close")->assertStatus(409)->assertJsonPath('error.code', 'edge_not_synced');
        $this->asToken($this->val1)->postJson("/api/v1/payroll-periods/{$period['id']}/sync-waivers", ['edge_node_id' => $edge, 'reason' => 'Site sans connexion depuis le 28'])
            ->assertCreated()->assertJsonPath('data.ready', true);
        $this->asToken($this->val1)->postJson("/api/v1/payroll-runs/{$run['id']}/close")->assertOk()->assertJsonPath('data.status', 'closed')
            ->assertJsonPath('data.period.status', 'closed');
        $this->asToken($this->prep)->getJson("/api/v1/payroll-adjustments/{$bonus['id']}")->assertJsonPath('data.status', 'applied');
        $this->asToken($this->prep)->postJson("/api/v1/payroll-run-items/{$itemA['id']}/exclude", ['comment' => 'Test'])->assertStatus(409);
        // Les journées de présence consommées par la paie sont verrouillées.
        $this->assertSame(2, $this->owner()->table('attendance_summaries')->where('employee_id', $b['id'])->where('locked_by_payroll_period_id', $period['id'])->count());

        // Portail : l'agent voit son bulletin, pas celui d'un autre.
        $mine = $this->asToken($this->login('amisi@insp.test'))->getJson('/api/v1/me/payslips')->assertOk()->assertJsonCount(1, 'data');
        $payslipId = $mine->json('data.0.id');
        $this->asToken($this->login('amisi@insp.test'), locale: 'en')->getJson('/api/v1/me/payslips')->assertJsonPath('data.0.payslip_number', $mine->json('data.0.payslip_number'));
        $this->asToken($this->login('amisi@insp.test'))->getJson("/api/v1/me/payslips/{$payslipId}")->assertOk()->assertJsonPath('data.totals.net', 740000);
        $this->asToken($other)->getJson("/api/v1/me/payslips/{$payslipId}")->assertNotFound();

        // Paiement : un lot par mode, validé par une autre personne, exporté puis confirmé ; jamais payé deux fois.
        $generated = $this->asToken($this->val1)->postJson("/api/v1/payroll-runs/{$run['id']}/payment-batches")->assertOk()
            ->assertJsonCount(1, 'data.batches')->assertJsonPath('data.without_payment_method', 1);
        $batch = $generated->json('data.batches.0.id');
        $this->asToken($this->val1)->postJson("/api/v1/payment-batches/{$batch}/approve")->assertStatus(403);
        $this->asToken($this->val2)->postJson("/api/v1/payment-batches/{$batch}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $csv = $this->asToken($this->val2)->get("/api/v1/payment-batches/{$batch}/export")->assertOk()->streamedContent();
        $this->assertStringContainsString('"001234567890"', $csv);
        $this->assertStringContainsString('"740000.00"', $csv);
        $this->asToken($this->val2)->postJson("/api/v1/payment-batches/{$batch}/confirm", ['all_paid' => true])->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->asToken($this->val1)->postJson("/api/v1/payroll-runs/{$run['id']}/payment-batches")->assertJsonCount(0, 'data.batches');
    }

    public function test_rule_versions_formulas_and_simulations(): void
    {
        $component = $this->payComponent('PRIME', 'bonus');
        $this->asToken($this->prep)->postJson('/api/v1/payroll-rules', ['payroll_component_id' => $component['id'], 'calculation_method' => 'formula',
            'valid_from' => '2026-01-01', 'param_expression' => 'BASE * (0.1'])->assertStatus(422)->assertJsonValidationErrorFor('param_expression', 'error.errors');
        $this->asToken($this->prep)->postJson('/api/v1/payroll-rules', ['payroll_component_id' => $component['id'], 'calculation_method' => 'bracket_scale',
            'valid_from' => '2026-01-01', 'param_brackets' => '0;abc;5'])->assertStatus(422)->assertJsonValidationErrorFor('param_brackets', 'error.errors');
        $this->asToken($this->prep)->postJson('/api/v1/payroll-rules', ['payroll_component_id' => $component['id'], 'calculation_method' => 'percentage',
            'valid_from' => '2026-01-01', 'param_rate' => 5, 'param_base' => 'INCONNU'])->assertStatus(422);

        $v1 = $this->rule($component, 'fixed_amount', 20, ['param_amount' => 1000]);
        $v2 = $this->asToken($this->prep)->postJson("/api/v1/payroll-rules/{$v1['id']}/new-version", ['valid_from' => '2026-07-01'])->assertCreated()->json('data');
        $this->assertSame([2, 'draft'], [$v2['version'], $v2['status']]);
        $this->asToken($this->prep)->patchJson("/api/v1/payroll-rules/{$v2['id']}", ['param_amount' => 1500])->assertOk()->assertJsonPath('data.param_amount', 1500);
        $this->asToken($this->param)->postJson("/api/v1/payroll-rules/{$v2['id']}/approve")->assertOk();
        $this->asToken($this->prep)->getJson("/api/v1/payroll-rules/{$v1['id']}")->assertJsonPath('data.valid_to', '2026-06-30');

        // Une simulation se calcule mais ne se soumet jamais à validation.
        $this->hire('Kabila', 1);
        $period = $this->make('payroll-periods', ['code' => '2026-08', 'period_start' => '2026-08-01', 'period_end' => '2026-08-31'], $this->prep);
        $sim = $this->make('payroll-runs', ['payroll_period_id' => $period['id'], 'run_type' => 'simulation'], $this->prep);
        $this->asToken($this->prep)->postJson("/api/v1/payroll-runs/{$sim['id']}/calculate")->assertOk()->assertJsonPath('data.total_gross', 1500);
        $this->asToken($this->prep)->postJson("/api/v1/payroll-runs/{$sim['id']}/submit")->assertStatus(409)->assertJsonPath('error.code', 'simulation_not_approvable');
        // Sans le droit de paie, aucune lecture.
        $this->asToken($this->hr)->getJson("/api/v1/payroll-runs/{$sim['id']}")->assertStatus(403);
    }

    public function test_formula_and_brackets_engine(): void
    {
        $this->assertEqualsWithDelta(65.0, Formula::evaluate('max(BASE * 0.1, 50) + if(SERVICE_YEARS >= 5, 5, 0)', ['BASE' => 600, 'SERVICE_YEARS' => 6]), 0.0001);
        $this->assertEqualsWithDelta(0.0, Formula::evaluate('A / 0', ['A' => 3]), 0.0001);
        $this->assertSame(['BASE', 'GROSS'], Formula::variables('round(BASE + gross, 2)'));
        [$progressive] = PayrollEngine::brackets(250000, [['from' => 0, 'to' => 100000, 'rate' => 0], ['from' => 100000, 'to' => 200000, 'rate' => 10], ['from' => 200000, 'rate' => 20]]);
        $this->assertEqualsWithDelta(20000.0, $progressive, 0.001);
        [$flat] = PayrollEngine::brackets(250000, [['from' => 0, 'to' => 200000, 'rate' => 5], ['from' => 200000, 'rate' => 10]], 'flat');
        $this->assertEqualsWithDelta(25000.0, $flat, 0.001);
        $this->assertSame(10.13, PayrollEngine::round(10.125));
        $this->assertSame(10.12, PayrollEngine::round(10.125, 'half_even'));
        $this->assertSame(10.13, PayrollEngine::round(10.121, 'up'));
    }
}
