<?php

namespace Tests\Feature\Organization;

use App\Modules\Organization\Reference\RdcOfficialRules;
use App\Modules\Payroll\Services\Formula;
use Database\Seeders\ReferenceSeeder;
use Tests\TestCase;

class RdcDefaultsTest extends TestCase
{
    private string $insp;

    private string $hr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->insp = $this->createOrganization('INSP');
        $this->createUser('rh@insp.test', [$this->insp], [$this->insp => ['settings.manage']]);
        $this->hr = $this->login('rh@insp.test');
    }

    public function test_catalog_lists_every_value_with_its_source_and_status(): void
    {
        $data = $this->asToken($this->hr)->getJson('/api/v1/settings/rdc-defaults')->assertOk()->json('data');
        foreach (['settings', 'leave_types', 'payroll'] as $group) {
            foreach ($data[$group] as $row) {
                $this->assertArrayHasKey($row['source'], $data['sources'], $group);
                $this->assertContains($row['status'], ['confirmed', 'to_verify']);
                $this->assertNotEmpty($row['articles']);
            }
        }
        $this->assertCount(10, $data['public_holidays']['days']);
    }

    public function test_applying_defaults_is_idempotent_keeps_existing_values_and_leaves_payroll_rules_in_draft(): void
    {
        // Valeur déjà décidée par l'institution : jamais écrasée.
        $this->asToken($this->hr)->putJson('/api/v1/settings/retirement.age_limit', ['value' => 60])->assertOk();

        $report = $this->asToken($this->hr)->postJson('/api/v1/settings/rdc-defaults')->assertOk()->json('data');
        $this->assertSame(['retirement.age_limit'], $report['settings']['kept']);
        $this->assertSame(['retirement.max_service_years', 'payroll.approval_levels'], $report['settings']['created']);
        $this->assertCount(count(RdcOfficialRules::leaveTypes()), $report['leave_types']['created']);
        $this->assertCount(count(RdcOfficialRules::payroll()), $report['payroll']['created']);

        $settings = collect($this->asToken($this->hr)->getJson('/api/v1/settings')->json('data'))->keyBy('key');
        $this->assertSame(60, $settings['retirement.age_limit']['value']);
        $this->assertSame(35, $settings['retirement.max_service_years']['value']);
        $this->assertSame(2, $settings['payroll.approval_levels']['value']);
        $this->assertStringContainsString('16/013', $settings['retirement.max_service_years']['history'][0]['description']);

        $db = $this->owner();
        $this->assertSame(30.0, (float) $db->table('leave_types')->where('organization_id', $this->insp)->where('code', 'RECONST')->value('entitlement_days'));
        $this->assertFalse((bool) $db->table('leave_types')->where('organization_id', $this->insp)->where('code', 'CT_ANNUEL')->value('is_active'));
        $this->assertSame(0, $db->table('payroll_rules')->where('organization_id', $this->insp)->where('status', '<>', 'draft')->count());
        $this->assertSame(0, $db->table('payroll_rules')->where('organization_id', $this->insp)->whereNull('legal_reference')->count());

        // Deuxième chargement : rien n'est recréé.
        $again = $this->asToken($this->hr)->postJson('/api/v1/settings/rdc-defaults')->assertOk()->json('data');
        $this->assertSame([], $again['settings']['created']);
        $this->assertSame([], $again['leave_types']['created']);
        $this->assertSame([], $again['payroll']['created']);
    }

    public function test_national_public_holidays_are_seeded_once(): void
    {
        foreach ([1, 2] as $run) {
            $this->artisan('db:seed', ['--class' => ReferenceSeeder::class, '--database' => 'pgsql_owner', '--force' => true]);
        }
        $this->assertSame(10, $this->owner()->table('public_holidays')->whereNull('organization_id')
            ->whereBetween('holiday_date', ['2027-01-01', '2027-12-31'])->count());
    }

    /** Barème mensuel IPR/IRPP : 3 % / 15 % / 30 % / 40 %, plafond 30 % de la base, minimum 2 000 FC. */
    public function test_ipr_monthly_scale(): void
    {
        $tax = fn (float $base) => round(Formula::evaluate(RdcOfficialRules::IPR_EXPRESSION, ['IPR_BASE' => $base]), 2);
        $this->assertSame(0.0, $tax(0));
        $this->assertSame(2000.0, $tax(50000));            // 3 % = 1 500 < minimum
        $this->assertSame(3000.0, $tax(100000));           // 3 %
        $this->assertSame(130560.0, $tax(1000000));        // 4 860 + 15 % x 838 000
        $this->assertSame(1350560.0, $tax(5000000));       // 4 860 + 245 700 + 540 000 + 560 000 (< 30 %)
    }
}
