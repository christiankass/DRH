<?php

namespace App\Modules\Organization\Services;

use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Organization\Reference\RdcOfficialRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Charge dans l'institution courante le paramétrage de référence des textes officiels de la RDC
 * (RdcOfficialRules). Opération idempotente et non destructive : un paramètre déjà saisi, un type
 * de congé ou une rubrique de paie existant (même code) est laissé tel quel. Les règles de paie
 * sont créées en brouillon, à valider par une autre personne que leur auteur.
 */
class RdcDefaults
{
    public function __construct(private readonly TenantContext $tenant, private readonly Settings $settings) {}

    /** @return array{settings: array{created: list<string>, kept: list<string>}, leave_types: array{created: list<string>, kept: list<string>}, payroll: array{created: list<string>, kept: list<string>}} */
    public function apply(): array
    {
        $org = $this->tenant->organizationId();
        $report = ['settings' => ['created' => [], 'kept' => []], 'leave_types' => ['created' => [], 'kept' => []], 'payroll' => ['created' => [], 'kept' => []]];

        DB::transaction(function () use ($org, &$report) {
            foreach (RdcOfficialRules::settings() as $s) {
                $exists = DB::table('organization_settings')->where('organization_id', $org)->where('key', $s['key'])->exists();
                if ($exists) {
                    $report['settings']['kept'][] = $s['key'];

                    continue;
                }
                $this->settings->set($s['key'], $s['value'], $s['valid_from'], RdcOfficialRules::reference($s['source'], $s['articles']));
                $report['settings']['created'][] = $s['key'];
            }

            foreach (RdcOfficialRules::leaveTypes() as $t) {
                if (DB::table('leave_types')->where('organization_id', $org)->where('code', $t['code'])->exists()) {
                    $report['leave_types']['kept'][] = $t['code'];

                    continue;
                }
                DB::table('leave_types')->insert([
                    'id' => (string) Str::uuid7(), 'organization_id' => $org, 'code' => $t['code'],
                    'name' => json_encode($t['name'], JSON_UNESCAPED_UNICODE), 'category' => $t['category'],
                    'is_paid' => $t['is_paid'] ?? true, 'tracks_balance' => $t['tracks_balance'], 'accrual_method' => $t['accrual_method'],
                    'entitlement_days' => $t['entitlement_days'] ?? null, 'day_count_method' => $t['day_count_method'],
                    'max_carry_over_days' => $t['max_carry_over_days'] ?? null, 'max_consecutive_days' => $t['max_consecutive_days'] ?? null,
                    'min_service_months' => $t['min_service_months'] ?? null, 'eligible_sex' => $t['eligible_sex'] ?? null,
                    'requires_document' => $t['requires_document'] ?? false, 'allows_half_day' => $t['allows_half_day'] ?? true,
                    'valid_from' => RdcOfficialRules::SOURCES[$t['source']]['date'], 'is_active' => $t['is_active'],
                ]);
                $report['leave_types']['created'][] = $t['code'];
            }

            foreach (RdcOfficialRules::payroll() as $c) {
                if (DB::table('payroll_components')->where('organization_id', $org)->where('code', $c['code'])->exists()) {
                    $report['payroll']['kept'][] = $c['code'];

                    continue;
                }
                $componentId = (string) Str::uuid7();
                DB::table('payroll_components')->insert([
                    'id' => $componentId, 'organization_id' => $org, 'code' => $c['code'],
                    'name' => json_encode($c['name'], JSON_UNESCAPED_UNICODE), 'component_type' => $c['component_type'],
                    'is_taxable' => false, 'is_contributory' => false, 'is_recurring' => true, 'affects_net' => $c['affects_net'],
                    'display_order' => $c['display_order'], 'payslip_section' => $c['payslip_section'], 'is_active' => true,
                ]);
                $rule = $c['rule'];
                DB::table('payroll_rules')->insert([
                    'id' => (string) Str::uuid7(), 'organization_id' => $org, 'payroll_component_id' => $componentId, 'version' => 1,
                    'calculation_method' => $rule['calculation_method'], 'parameters' => json_encode($rule['parameters']),
                    'conditions' => '{}', 'base_component_codes' => isset($rule['base_component_codes']) ? '{'.implode(',', $rule['base_component_codes']).'}' : null,
                    'calculation_sequence' => $rule['calculation_sequence'], 'valid_from' => $c['valid_from'],
                    'legal_reference' => RdcOfficialRules::reference($c['source'], $c['articles']), 'status' => 'draft',
                    'created_by' => $this->tenant->userId(),
                ]);
                $report['payroll']['created'][] = $c['code'];
            }
        });

        return $report;
    }
}
