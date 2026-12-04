<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Organization\Services\Settings;
use App\Modules\Payroll\Models\EmployeeCompensation;
use App\Modules\Payroll\Models\PayrollAdjustment;
use App\Modules\Payroll\Models\PayrollCalculation;
use App\Modules\Payroll\Models\PayrollComponent;
use App\Modules\Payroll\Models\PayrollRule;
use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\Payroll\Models\PayrollRunItem;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Moteur de paie (M09). Il n'embarque aucune règle officielle : il applique, dans l'ordre de
 * calcul, les règles actives paramétrées par l'institution (montant fixe, taux, grille,
 * barème par tranches, quantité, formule, saisie) et les éléments individuels validés (M10),
 * puis les régularisations approuvées de la période.
 *
 * Net = Brut - Retenues - Cotisations salariales - Impôts (§4.2.C). Chaque ligne garde la
 * version de règle appliquée et sa copie : un bulletin est toujours reproductible (RG011).
 */
class PayrollEngine
{
    private const EARNINGS = ['base_salary', 'bonus', 'allowance', 'benefit_in_kind'];

    /** Variables offertes aux formules, en plus des codes de rubriques. */
    public const VARIABLES = ['GROSS', 'TAXABLE', 'CONTRIBUTORY', 'WORKED_DAYS', 'ABSENT_DAYS', 'EXPECTED_DAYS', 'PERIOD_DAYS',
        'OVERTIME_HOURS', 'GRADE_STEP', 'SERVICE_YEARS', 'BASE_SALARY'];

    private array $rateCache = [];

    public function __construct(private readonly TenantContext $tenant, private readonly Settings $settings) {}

    /** Règles actives à une date, dans l'ordre de calcul. */
    public function activeRules(string $date): Collection
    {
        return PayrollRule::query()->with('component')->where('status', 'active')
            ->where('valid_from', '<=', $date)->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $date))
            ->whereHas('component', fn ($q) => $q->where('is_active', true))
            ->get()->sortBy(fn (PayrollRule $r) => sprintf('%05d-%05d-%s', $r->calculation_sequence, $r->component->display_order, $r->component->code))->values();
    }

    /** Calcul (ou recalcul) complet d'une exécution : les lignes précédentes sont remplacées. */
    public function calculate(PayrollRun $run): PayrollRun
    {
        if (! in_array($run->status, ['draft', 'calculated'], true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        $period = $run->period;
        if ($period->status === 'closed') {
            throw ApiException::make('period_closed', 409);
        }
        $start = $period->period_start->toDateString();
        $end = $period->period_end->toDateString();
        $rules = $this->activeRules($end);
        $currency = $run->currency;

        return DB::transaction(function () use ($run, $period, $start, $end, $rules, $currency) {
            PayrollRunItem::query()->where('payroll_run_id', $run->id)->delete();
            $population = $this->population($run, $start, $end);
            $adjustments = PayrollAdjustment::query()->with('component')->where('target_period_id', $period->id)->where('status', 'approved')
                ->whereIn('employee_id', $population->pluck('employee_id'))->get()->groupBy('employee_id');
            $onlyAdjustments = $run->run_type === 'regularization';
            $threshold = $this->settings->get('payroll.variation_alert_percent', null, $end);
            $totals = ['gross' => 0.0, 'net' => 0.0, 'employer' => 0.0, 'count' => 0];
            $checksum = [];

            foreach ($population as $row) {
                $context = $this->context($row, $start, $end);
                $lines = $onlyAdjustments ? [] : $this->computeLines($rules, $row->employee_id, $context, $start, $end, $currency);
                foreach ($adjustments->get($row->employee_id, collect()) as $adjustment) {
                    $lines[] = $this->adjustmentLine($adjustment, $currency, $end, $context);
                }
                if (! $lines) {
                    continue;
                }
                $item = $this->storeItem($run, $row, $lines, $context, $currency, $threshold);
                $totals['gross'] += $item->gross_amount;
                $totals['net'] += $item->net_amount;
                $totals['employer'] += $item->gross_amount + $item->total_employer_contributions;
                $totals['count']++;
                $checksum[] = [$row->employee_id, array_map(fn ($l) => [$l['component_code'], $l['amount']], $lines)];
            }

            $run->update([
                'status' => 'calculated', 'calculated_at' => now(), 'employee_count' => $totals['count'],
                'total_gross' => round($totals['gross'], 2), 'total_net' => round($totals['net'], 2), 'total_employer_cost' => round($totals['employer'], 2),
                'parameters_snapshot' => $this->snapshot($rules, $end),
                'inputs_checksum' => hash('sha256', json_encode($checksum)),
            ]);

            return $run->fresh();
        });
    }

    /** Relations d'emploi payables sur la période, filtrées par le périmètre de l'exécution. */
    private function population(PayrollRun $run, string $start, string $end): Collection
    {
        $scope = $run->scope ?? [];

        return DB::table('employment_contracts as c')->join('employees as e', 'e.id', '=', 'c.employee_id')
            ->whereIn('c.status', ['active', 'suspended', 'ended', 'terminated'])->whereNull('e.deleted_at')
            ->where('c.start_date', '<=', $end)->where(fn ($q) => $q->whereNull('c.end_date')->orWhere('c.end_date', '>=', $start))
            ->when($scope['employee_ids'] ?? null, fn ($q, $ids) => $q->whereIn('c.employee_id', $ids))
            ->when($scope['department_ids'] ?? null, fn ($q, $ids) => $q->whereIn('c.employee_id', DB::table('employee_assignments')
                ->whereIn('department_id', $ids)->where('is_primary', true)->where('start_date', '<=', $end)
                ->where(fn ($w) => $w->whereNull('end_date')->orWhere('end_date', '>=', $start))->select('employee_id')))
            ->orderBy('c.employee_id')->orderBy('c.start_date')
            ->get(['c.id as contract_id', 'c.employee_id', 'c.contract_type_id', 'c.start_date', 'c.end_date', 'c.status as contract_status', 'e.hire_date'])
            ->unique('employee_id')->values();
    }

    /** Situation de l'agent à la fin de la période et compteurs de présence. */
    private function context(object $row, string $start, string $end): array
    {
        $grade = DB::table('employee_grades as g')->leftJoin('job_grades as j', 'j.id', '=', 'g.job_grade_id')
            ->where('g.employee_id', $row->employee_id)->where('g.start_date', '<=', $end)
            ->where(fn ($q) => $q->whereNull('g.end_date')->orWhere('g.end_date', '>=', $end))
            ->first(['g.job_grade_id', 'g.step', 'j.job_category_id']);
        $assignment = DB::table('employee_assignments')->where('employee_id', $row->employee_id)->where('is_primary', true)
            ->where('start_date', '<=', $end)->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $end))
            ->orderByDesc('start_date')->first(['department_id', 'site_id', 'position_id']);
        $sex = DB::table('employees as e')->join('people as p', 'p.id', '=', 'e.person_id')->where('e.id', $row->employee_id)->value('p.sex');

        // Jours attendus : jours ouvrables (lundi-vendredi) hors fériés, limités à la durée du contrat.
        $from = max($start, $row->start_date);
        $to = min($end, $row->end_date ?? $end);
        $holidays = DB::table('public_holidays')->whereBetween('holiday_date', [$from, $to])->pluck('holiday_date')
            ->map(fn ($d) => substr((string) $d, 0, 10))->all();
        $expected = 0;
        foreach (CarbonPeriod::create($from, $to) as $day) {
            if (! $day->isWeekend() && ! in_array($day->toDateString(), $holidays, true)) {
                $expected++;
            }
        }
        $periodWorking = $expected;
        if ($from !== $start || $to !== $end) {
            $periodWorking = 0;
            foreach (CarbonPeriod::create($start, $end) as $day) {
                if (! $day->isWeekend() && ! DB::table('public_holidays')->where('holiday_date', $day->toDateString())->exists()) {
                    $periodWorking++;
                }
            }
        }
        $absent = (int) DB::table('attendance_summaries')->where('employee_id', $row->employee_id)
            ->whereBetween('work_date', [$from, $to])->where('day_status', 'absent')->count();
        $overtimeMinutes = (int) DB::table('overtime_records')->where('employee_id', $row->employee_id)
            ->whereBetween('work_date', [$start, $end])->where('status', 'approved')->sum('minutes');

        return [
            'employee_id' => $row->employee_id, 'contract_id' => $row->contract_id, 'contract_type_id' => $row->contract_type_id,
            'job_grade_id' => $grade?->job_grade_id, 'grade_step' => $grade?->step, 'job_category_id' => $grade?->job_category_id,
            'department_id' => $assignment?->department_id, 'site_id' => $assignment?->site_id, 'position_id' => $assignment?->position_id,
            'sex' => $sex, 'service_years' => $row->hire_date ? CarbonImmutable::parse($row->hire_date)->diffInYears(CarbonImmutable::parse($end)) : 0,
            'expected_days' => $expected, 'period_working_days' => $periodWorking, 'absent_days' => min($absent, $expected),
            'worked_days' => max($expected - $absent, 0), 'period_days' => CarbonImmutable::parse($start)->diffInDays(CarbonImmutable::parse($end)) + 1,
            'overtime_hours' => round($overtimeMinutes / 60, 2), 'anomalies' => [],
        ];
    }

    /** Conditions d'une règle : {"contract_type_ids": [...], "job_grade_ids": [...], "sex": "F", "min_service_years": 5...}. */
    public static function matches(array $conditions, array $context): bool
    {
        foreach ($conditions as $key => $expected) {
            if ($expected === null || $expected === [] || $expected === '') {
                continue;
            }
            $ok = match (true) {
                $key === 'min_service_years' => $context['service_years'] >= (float) $expected,
                $key === 'max_service_years' => $context['service_years'] <= (float) $expected,
                $key === 'min_step' => (int) $context['grade_step'] >= (int) $expected,
                $key === 'max_step' => $context['grade_step'] !== null && (int) $context['grade_step'] <= (int) $expected,
                str_ends_with($key, '_ids') => in_array($context[substr($key, 0, -4).'_id'] ?? null, (array) $expected, true),
                default => ($context[$key] ?? null) == $expected,
            };
            if (! $ok) {
                return false;
            }
        }

        return true;
    }

    /** @return list<array<string, mixed>> lignes calculées dans l'ordre */
    private function computeLines(Collection $rules, string $employeeId, array &$context, string $start, string $end, string $currency): array
    {
        $compensations = EmployeeCompensation::query()->with('component')->where('employee_id', $employeeId)->where('status', 'active')
            ->where('start_date', '<=', $end)->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $start))
            ->get()->keyBy('payroll_component_id');
        $lines = [];
        $values = [];

        $ruled = $rules->filter(fn (PayrollRule $r) => self::matches($r->conditions ?? [], $context))->pluck('payroll_component_id')->flip()->all();

        // Éléments individuels validés sans règle (avantages, retenues récurrentes) : montant tel que
        // décidé, calculé en premier pour entrer dans les assiettes des règles.
        foreach ($compensations as $componentId => $compensation) {
            if (isset($ruled[$componentId]) || ! $compensation->component?->is_active || $compensation->amount === null) {
                continue;
            }
            $amount = (float) $compensation->amount * ($compensation->quantity ?? 1);
            [$converted, $rate, $rateId] = $this->convert($amount, $compensation->currency ?? $currency, $currency, $end, $context);
            if ($converted === null) {
                continue;
            }
            $lines[] = $this->line($compensation->component, null, round($converted, 2), $currency, [
                'employee_compensation_id' => $compensation->id, 'quantity' => $compensation->quantity, 'calculation_sequence' => 0,
                'original' => $rateId ? [$amount, $compensation->currency, $rateId] : null,
                'details' => ['source' => 'compensation', 'decision_reference' => $compensation->decision_reference],
            ]);
            $values[$compensation->component->code] = ($values[$compensation->component->code] ?? 0) + round($converted, 2);
        }

        foreach ($rules as $rule) {
            /** @var PayrollRule $rule */
            if (! self::matches($rule->conditions ?? [], $context)) {
                continue;
            }
            $line = $this->applyRule($rule, $compensations->get($rule->payroll_component_id), $values, $lines, $context, $currency, $end);
            if ($line) {
                $lines[] = $line;
                $values[$rule->component->code] = ($values[$rule->component->code] ?? 0) + $line['amount'];
            }
        }

        return $lines;
    }

    /** Assiette : somme des rubriques citées ou des agrégats GROSS, TAXABLE, CONTRIBUTORY. */
    private function base(array $codes, array $values, array $lines): float
    {
        $total = 0.0;
        foreach ($codes as $code) {
            $code = strtoupper($code);
            $total += match ($code) {
                'GROSS' => $this->aggregate($lines, fn ($l) => in_array($l['component_type'], self::EARNINGS, true) && $l['affects_net']),
                'TAXABLE' => $this->aggregate($lines, fn ($l) => in_array($l['component_type'], self::EARNINGS, true) && $l['is_taxable']),
                'CONTRIBUTORY' => $this->aggregate($lines, fn ($l) => in_array($l['component_type'], self::EARNINGS, true) && $l['is_contributory']),
                default => (float) ($values[$code] ?? 0),
            };
        }

        return $total;
    }

    private function aggregate(array $lines, callable $filter): float
    {
        return array_sum(array_map(fn ($l) => $l['amount'], array_filter($lines, $filter)));
    }

    private function variables(array $values, array $lines, array $context): array
    {
        return array_change_key_case($values, CASE_UPPER) + [
            'GROSS' => $this->base(['GROSS'], $values, $lines), 'TAXABLE' => $this->base(['TAXABLE'], $values, $lines),
            'CONTRIBUTORY' => $this->base(['CONTRIBUTORY'], $values, $lines), 'WORKED_DAYS' => $context['worked_days'],
            'ABSENT_DAYS' => $context['absent_days'], 'EXPECTED_DAYS' => $context['period_working_days'], 'PERIOD_DAYS' => $context['period_days'],
            'OVERTIME_HOURS' => $context['overtime_hours'], 'GRADE_STEP' => (float) ($context['grade_step'] ?? 0),
            'SERVICE_YEARS' => (float) $context['service_years'],
            'BASE_SALARY' => $this->aggregate($lines, fn ($l) => $l['component_type'] === 'base_salary'),
        ];
    }

    private function applyRule(PayrollRule $rule, ?EmployeeCompensation $compensation, array $values, array $lines, array &$context, string $currency, string $date): ?array
    {
        $p = $rule->parameters ?? [];
        $sourceCurrency = $compensation?->currency ?? ($p['currency'] ?? $currency);
        $base = null;
        $rate = null;
        $quantity = null;
        $details = [];

        switch ($rule->calculation_method) {
            case 'fixed_amount':
                $amount = (float) ($compensation?->amount ?? $p['amount'] ?? 0);
                break;
            case 'manual_input':
                if (! $compensation || $compensation->amount === null) {
                    return null;
                }
                $quantity = $compensation->quantity;
                $amount = (float) $compensation->amount * ($quantity ?? 1);
                break;
            case 'percentage':
                $base = $this->base($rule->base_component_codes ?: (array) ($p['base'] ?? ['GROSS']), $values, $lines);
                if (isset($p['base_ceiling']) && $base > (float) $p['base_ceiling']) {
                    $details['base_capped_from'] = $base;
                    $base = (float) $p['base_ceiling'];
                }
                $rate = (float) ($compensation?->rate ?? $p['rate'] ?? 0);
                $amount = $base * $rate / 100;
                $sourceCurrency = $currency;
                break;
            case 'grid_lookup':
                $scale = $this->gridAmount($context, $date);
                if (! $scale) {
                    $context['anomalies'][] = 'missing_grid_amount';

                    return null;
                }
                $amount = (float) $scale->base_amount;
                $sourceCurrency = $scale->currency;
                $details['salary_grid'] = $scale->grid_code;
                break;
            case 'bracket_scale':
                $base = $this->base($rule->base_component_codes ?: (array) ($p['base'] ?? ['TAXABLE']), $values, $lines);
                [$amount, $details['brackets']] = self::brackets($base, $p['brackets'] ?? [], $p['mode'] ?? 'progressive');
                $sourceCurrency = $currency;
                break;
            case 'per_unit':
                $quantity = match ($p['quantity_source'] ?? 'manual') {
                    'overtime_hours' => $context['overtime_hours'],
                    'absent_days' => $context['absent_days'],
                    'worked_days' => $context['worked_days'],
                    default => $compensation?->quantity,
                };
                if (! $quantity) {
                    return null;
                }
                if (isset($p['unit_base'])) {
                    $unit = $this->base((array) $p['unit_base'], $values, $lines) / max((float) ($p['divisor'] ?? 1), 0.0001);
                    $sourceCurrency = $currency;
                } else {
                    $unit = (float) ($compensation?->amount ?? $p['unit_amount'] ?? 0);
                }
                $unit *= (float) ($p['multiplier'] ?? 1);
                $rate = $unit;
                $amount = $quantity * $unit;
                break;
            case 'formula':
                try {
                    $amount = Formula::evaluate((string) ($p['expression'] ?? '0'), $this->variables($values, $lines, $context));
                } catch (InvalidArgumentException $e) {
                    $context['anomalies'][] = 'invalid_formula';

                    return null;
                }
                $details['expression'] = $p['expression'] ?? null;
                $sourceCurrency = $currency;
                break;
            default:
                return null;
        }

        // Proratisation : les jours d'absence non justifiée réduisent le montant (si la règle le prévoit).
        if (! empty($p['prorate']) && $context['period_working_days'] > 0) {
            $factor = $context['worked_days'] / $context['period_working_days'];
            if ($factor < 1) {
                $details['prorata'] = round($factor, 6);
                $amount *= $factor;
            }
        }
        if (isset($p['min_amount'])) {
            $amount = max($amount, (float) $p['min_amount']);
        }
        if (isset($p['max_amount'])) {
            $amount = min($amount, (float) $p['max_amount']);
        }
        $original = null;
        if ($sourceCurrency !== $currency) {
            [$converted, , $rateId] = $this->convert($amount, $sourceCurrency, $currency, $date, $context);
            if ($converted === null) {
                return null;
            }
            $original = [$amount, $sourceCurrency, $rateId];
            $amount = $converted;
        }
        $amount = self::round($amount, $rule->rounding_mode);
        if (abs($amount) < 0.005) {
            return null;
        }

        return $this->line($rule->component, $rule, $amount, $currency, [
            'base_amount' => $base !== null ? round($base, 2) : null, 'rate' => $rate, 'quantity' => $quantity,
            'employee_compensation_id' => $compensation?->id, 'calculation_sequence' => $rule->calculation_sequence,
            'original' => $original, 'details' => $details,
        ]);
    }

    /** Barème par tranches [{from, to, rate, fixed}] ; progressif (par défaut) ou taux unique de la tranche atteinte. */
    public static function brackets(float $base, array $brackets, string $mode = 'progressive'): array
    {
        usort($brackets, fn ($a, $b) => ($a['from'] ?? 0) <=> ($b['from'] ?? 0));
        $amount = 0.0;
        $trace = [];
        foreach ($brackets as $b) {
            $from = (float) ($b['from'] ?? 0);
            $to = isset($b['to']) && $b['to'] !== null && $b['to'] !== '' ? (float) $b['to'] : INF;
            if ($base <= $from && ! ($mode === 'flat' && $base == 0.0 && $from == 0.0)) {
                continue;
            }
            if ($mode === 'flat') {
                if ($base >= $from && $base <= $to) {
                    $amount = $base * (float) ($b['rate'] ?? 0) / 100 + (float) ($b['fixed'] ?? 0);
                    $trace = [['from' => $from, 'to' => is_infinite($to) ? null : $to, 'rate' => (float) ($b['rate'] ?? 0)]];
                }

                continue;
            }
            $slice = min($base, $to) - $from;
            $part = $slice * (float) ($b['rate'] ?? 0) / 100 + (float) ($b['fixed'] ?? 0);
            $amount += $part;
            $trace[] = ['from' => $from, 'to' => is_infinite($to) ? null : $to, 'rate' => (float) ($b['rate'] ?? 0), 'amount' => round($part, 2)];
        }

        return [$amount, $trace];
    }

    public static function round(float $amount, string $mode = 'half_up'): float
    {
        $cents = $amount * 100;

        return match ($mode) {
            'half_even' => round($cents, 0, PHP_ROUND_HALF_EVEN) / 100,
            'up' => ceil(round($cents, 6)) / 100,
            'down' => floor(round($cents, 6)) / 100,
            default => round($cents, 0, PHP_ROUND_HALF_UP) / 100,
        };
    }

    private function gridAmount(array $context, string $date): ?object
    {
        if (! $context['job_grade_id']) {
            return null;
        }

        return DB::table('salary_scales as s')->join('salary_grids as g', 'g.id', '=', 's.salary_grid_id')
            ->where('g.status', 'active')->where('g.valid_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('g.valid_to')->orWhere('g.valid_to', '>=', $date))
            ->where('s.job_grade_id', $context['job_grade_id'])->where('s.step', $context['grade_step'] ?? 1)
            ->orderByDesc('g.valid_from')->first(['s.base_amount', 'g.currency', 'g.code as grid_code']);
    }

    /** Conversion au taux le plus récent à la date (ou son inverse). @return array{0: ?float, 1: ?float, 2: ?string} */
    private function convert(float $amount, string $from, string $to, string $date, array &$context): array
    {
        if ($from === $to) {
            return [$amount, null, null];
        }
        $key = "{$from}{$to}{$date}";
        $this->rateCache[$key] ??= DB::table('currency_rates')->where('rate_date', '<=', $date)
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('base_currency', $from)->where('quote_currency', $to))
                ->orWhere(fn ($w) => $w->where('base_currency', $to)->where('quote_currency', $from)))
            ->orderByDesc('rate_date')->first() ?? false;
        $rate = $this->rateCache[$key];
        if (! $rate) {
            $context['anomalies'][] = "missing_currency_rate:{$from}-{$to}";

            return [null, null, null];
        }
        $factor = $rate->base_currency === $from ? (float) $rate->rate : 1 / (float) $rate->rate;

        return [$amount * $factor, $factor, $rate->id];
    }

    private function adjustmentLine(PayrollAdjustment $adjustment, string $currency, string $date, array &$context): array
    {
        $amount = (float) $adjustment->amount;
        $original = null;
        if ($adjustment->currency !== $currency) {
            [$converted, , $rateId] = $this->convert($amount, $adjustment->currency, $currency, $date, $context);
            $original = $converted === null ? null : [$amount, $adjustment->currency, $rateId];
            $amount = $converted ?? 0.0;
        }

        return $this->line($adjustment->component, null, round($amount, 2), $currency, [
            'payroll_adjustment_id' => $adjustment->id, 'calculation_sequence' => 900, 'original' => $original,
            'details' => ['adjustment_type' => $adjustment->adjustment_type, 'reason' => $adjustment->reason],
        ]);
    }

    private function line(PayrollComponent $component, ?PayrollRule $rule, float $amount, string $currency, array $extra): array
    {
        return [
            'payroll_component_id' => $component->id, 'payroll_rule_id' => $rule?->id,
            'employee_compensation_id' => $extra['employee_compensation_id'] ?? null, 'payroll_adjustment_id' => $extra['payroll_adjustment_id'] ?? null,
            'calculation_sequence' => $extra['calculation_sequence'] ?? 100, 'component_code' => $component->code,
            'component_type' => $component->component_type, 'label' => $component->name, 'affects_net' => $component->affects_net,
            'is_taxable' => $component->is_taxable, 'is_contributory' => $component->is_contributory,
            'base_amount' => $extra['base_amount'] ?? null, 'rate' => $extra['rate'] ?? null, 'quantity' => $extra['quantity'] ?? null,
            'amount' => $amount, 'currency' => $currency,
            'original_amount' => $extra['original'][0] ?? null, 'original_currency' => $extra['original'][1] ?? null, 'currency_rate_id' => $extra['original'][2] ?? null,
            'rule_snapshot' => $rule ? ['version' => $rule->version, 'method' => $rule->calculation_method, 'parameters' => $rule->parameters,
                'conditions' => $rule->conditions, 'base_component_codes' => $rule->base_component_codes, 'valid_from' => $rule->valid_from?->toDateString(),
                'legal_reference' => $rule->legal_reference] : null,
            'details' => $extra['details'] ?? [],
        ];
    }

    private function storeItem(PayrollRun $run, object $row, array $lines, array $context, string $currency, mixed $threshold): PayrollRunItem
    {
        $sum = fn (array $types, bool $netOnly = false) => round(array_sum(array_map(fn ($l) => $l['amount'],
            array_filter($lines, fn ($l) => in_array($l['component_type'], $types, true) && (! $netOnly || $l['affects_net'])))), 2);
        $gross = $sum(self::EARNINGS, true);
        $deductions = $sum(['deduction', 'advance_recovery'], true);
        $contributions = $sum(['employee_contribution'], true);
        $taxes = $sum(['tax'], true);
        $net = round($gross - $deductions - $contributions - $taxes, 2);

        $anomalies = array_values(array_unique($context['anomalies']));
        if ($net < 0) {
            $anomalies[] = 'negative_net';
        }
        $hasMethod = DB::table('employee_payment_methods')->where('employee_id', $row->employee_id)->whereNull('valid_to')->exists();
        if (! $hasMethod) {
            $anomalies[] = 'no_payment_method';
        }
        $previous = DB::table('payroll_run_items as i')->join('payroll_runs as r', 'r.id', '=', 'i.payroll_run_id')
            ->join('payroll_periods as p', 'p.id', '=', 'r.payroll_period_id')
            ->where('i.employee_id', $row->employee_id)->where('r.status', 'closed')->where('r.run_type', 'regular')
            ->where('p.period_end', '<', $run->period->period_start)->whereNotIn('i.status', ['cancelled', 'excluded'])
            ->orderByDesc('p.period_end')->value('i.net_amount');
        if ($previous !== null && $threshold !== null && (float) $previous > 0
            && abs($net - (float) $previous) / (float) $previous * 100 > (float) $threshold) {
            $anomalies[] = 'net_variation';
        }

        $item = PayrollRunItem::create([
            'payroll_run_id' => $run->id, 'payroll_period_id' => $run->payroll_period_id, 'run_type' => $run->run_type,
            'employee_id' => $row->employee_id, 'employment_contract_id' => $row->contract_id, 'currency' => $currency,
            'gross_amount' => $gross, 'total_deductions' => $deductions, 'total_employee_contributions' => $contributions,
            'total_taxes' => $taxes, 'net_amount' => $net, 'total_employer_contributions' => $sum(['employer_contribution']),
            'worked_days' => $context['worked_days'], 'previous_net_amount' => $previous,
            'anomaly_flags' => array_values(array_unique($anomalies)), 'status' => $anomalies ? 'flagged' : 'calculated',
        ]);
        foreach ($lines as $line) {
            PayrollCalculation::create(['payroll_run_item_id' => $item->id] + array_diff_key($line, array_flip(['affects_net', 'is_taxable', 'is_contributory'])));
        }

        return $item;
    }

    /** Recalcule les totaux d'une exécution (après exclusion ou réintégration d'un agent). */
    public function refreshTotals(PayrollRun $run): void
    {
        $t = DB::table('payroll_run_items')->where('payroll_run_id', $run->id)->whereNotIn('status', ['excluded', 'cancelled'])
            ->selectRaw('count(*) as c, coalesce(sum(gross_amount),0) as g, coalesce(sum(net_amount),0) as n, coalesce(sum(gross_amount + total_employer_contributions),0) as e')->first();
        $run->update(['employee_count' => (int) $t->c, 'total_gross' => (float) $t->g, 'total_net' => (float) $t->n, 'total_employer_cost' => (float) $t->e]);
    }

    /** Instantané des paramètres utilisés (obligatoire à la clôture, RG018). */
    private function snapshot(Collection $rules, string $date): array
    {
        return [
            'date' => $date,
            'rules' => $rules->map(fn (PayrollRule $r) => ['id' => $r->id, 'component' => $r->component->code, 'version' => $r->version,
                'method' => $r->calculation_method, 'parameters' => $r->parameters, 'conditions' => $r->conditions,
                'base_component_codes' => $r->base_component_codes, 'sequence' => $r->calculation_sequence])->values()->all(),
            'grids' => DB::table('salary_grids')->where('status', 'active')->where('valid_from', '<=', $date)
                ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $date))->get(['id', 'code', 'currency', 'valid_from'])->all(),
            'currency_rates' => DB::table('currency_rates')->where('rate_date', '<=', $date)->orderByDesc('rate_date')->limit(20)
                ->get(['id', 'base_currency', 'quote_currency', 'rate', 'rate_date'])->all(),
            'settings' => ['variation_alert_percent' => $this->settings->get('payroll.variation_alert_percent', null, $date)],
        ];
    }
}
