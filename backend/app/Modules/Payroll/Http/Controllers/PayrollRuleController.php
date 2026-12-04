<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Payroll\Models\PayrollComponent;
use App\Modules\Payroll\Models\PayrollRule;
use App\Modules\Payroll\Services\Formula;
use App\Modules\Payroll\Services\PayrollEngine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Règles de calcul versionnées (RG011, D-PAIE-2/3). Les paramètres (montants, taux, tranches,
 * formules) sont saisis par l'institution d'après ses textes de référence. Une règle validée
 * (par une autre personne que son auteur) ne se modifie plus : on crée une nouvelle version.
 *
 * Champs simplifiés acceptés en plus de « parameters » et « conditions » (JSON) :
 * param_amount, param_rate, param_base (codes séparés par des virgules), param_brackets (une
 * tranche par ligne « de;à;taux[;fixe] »), param_mode, param_quantity_source, param_unit_amount,
 * param_unit_base, param_divisor, param_multiplier, param_expression, param_prorate,
 * param_currency, param_min_amount, param_max_amount ; condition_contract_type_id,
 * condition_job_grade_id, condition_job_category_id, condition_department_id, condition_site_id,
 * condition_sex, condition_min_service_years.
 */
class PayrollRuleController extends CrudController
{
    private const PARAMS = ['amount', 'rate', 'mode', 'quantity_source', 'unit_amount', 'divisor', 'multiplier', 'expression', 'prorate', 'currency', 'min_amount', 'max_amount'];

    private const CONDITIONS = ['contract_type_id' => 'contract_types', 'job_grade_id' => 'job_grades', 'job_category_id' => 'job_categories',
        'department_id' => 'departments', 'site_id' => 'sites'];

    protected function model(): string
    {
        return PayrollRule::class;
    }

    protected function table(): string
    {
        return 'payroll_rules';
    }

    protected function viewPermission(): string
    {
        return 'payroll.view';
    }

    protected function managePermission(): string
    {
        return 'payroll.configure';
    }

    protected function hasCode(): bool
    {
        return false;
    }

    protected function i18nFields(): array
    {
        return [];
    }

    protected function query(Request $request): Builder
    {
        $request->validate(['payroll_component_id' => ['nullable', 'uuid'], 'status' => ['nullable', Rule::in(['draft', 'active', 'retired'])]]);

        return PayrollRule::query()->with('component')
            ->when($request->query('payroll_component_id'), fn ($q, $id) => $q->where('payroll_component_id', $id))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderBy('calculation_sequence')->orderByDesc('version');
    }

    protected function editable(Model $model): bool
    {
        return $model->status === 'draft';
    }

    protected function rules(?Model $model): array
    {
        $p = $model ? 'sometimes' : 'required';
        $org = $this->tenant()->organizationId();
        $rules = [
            'payroll_component_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('payroll_components')],
            'calculation_method' => [$p, Rule::in(PayrollRule::METHODS)],
            'parameters' => ['sometimes', 'array'],
            'conditions' => ['sometimes', 'array'],
            'base_component_codes' => ['sometimes', 'nullable', 'array'],
            'base_component_codes.*' => ['string', 'max:30'],
            'calculation_sequence' => ['sometimes', 'integer', 'between:1,999'],
            'rounding_mode' => ['sometimes', Rule::in(PayrollRule::ROUNDING)],
            'valid_from' => [$p, 'date'],
            'valid_to' => ['sometimes', 'nullable', 'date', 'after_or_equal:valid_from'],
            'legal_reference' => ['sometimes', 'nullable', 'string', 'max:255'],
            'param_amount' => ['sometimes', 'nullable', 'numeric'],
            'param_rate' => ['sometimes', 'nullable', 'numeric', 'between:-1000,1000'],
            'param_base' => ['sometimes', 'nullable', 'string', 'max:500'],
            'param_brackets' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'param_mode' => ['sometimes', 'nullable', Rule::in(['progressive', 'flat'])],
            'param_quantity_source' => ['sometimes', 'nullable', Rule::in(['manual', 'overtime_hours', 'absent_days', 'worked_days'])],
            'param_unit_amount' => ['sometimes', 'nullable', 'numeric'],
            'param_unit_base' => ['sometimes', 'nullable', 'string', 'max:500'],
            'param_divisor' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'param_multiplier' => ['sometimes', 'nullable', 'numeric', 'gt:0'],
            'param_expression' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'param_prorate' => ['sometimes', 'nullable', 'boolean'],
            'param_currency' => ['sometimes', 'nullable', 'string', 'size:3', Rule::exists('currencies', 'code')],
            'param_min_amount' => ['sometimes', 'nullable', 'numeric'],
            'param_max_amount' => ['sometimes', 'nullable', 'numeric'],
            'condition_sex' => ['sometimes', 'nullable', Rule::in(['M', 'F'])],
            'condition_min_service_years' => ['sometimes', 'nullable', 'integer', 'between:0,60'],
        ];
        foreach (self::CONDITIONS as $field => $table) {
            $rules["condition_{$field}"] = ['sometimes', 'nullable', 'uuid', Rule::exists($table, 'id')->where('organization_id', $org)];
        }

        return $rules;
    }

    /** Assemble paramètres et conditions, numérote la version et contrôle la cohérence de la méthode. */
    protected function prepare(array $data, ?Model $model): array
    {
        /** @var PayrollRule|null $model */
        $params = $data['parameters'] ?? $model?->parameters ?? [];
        $conditions = $data['conditions'] ?? $model?->conditions ?? [];
        foreach (self::PARAMS as $key) {
            if (array_key_exists("param_{$key}", $data)) {
                $value = $data["param_{$key}"];
                if ($value === null || $value === '') {
                    unset($params[$key]);
                } else {
                    $params[$key] = is_numeric($value) && ! in_array($key, ['expression', 'currency', 'mode', 'quantity_source'], true) ? (float) $value : $value;
                }
            }
            unset($data["param_{$key}"]);
        }
        if (array_key_exists('param_unit_base', $data)) {
            $codes = self::codes($data['param_unit_base']);
            if ($codes) {
                $params['unit_base'] = $codes;
            } else {
                unset($params['unit_base']);
            }
            unset($data['param_unit_base']);
        }
        if (array_key_exists('param_base', $data)) {
            $data['base_component_codes'] = self::codes($data['param_base']);
            unset($data['param_base']);
        }
        if (array_key_exists('param_brackets', $data)) {
            $params['brackets'] = self::parseBrackets((string) $data['param_brackets']);
            unset($data['param_brackets']);
        }
        foreach (self::CONDITIONS + ['sex' => null, 'min_service_years' => null] as $field => $table) {
            if (! array_key_exists("condition_{$field}", $data)) {
                continue;
            }
            $value = $data["condition_{$field}"];
            $key = $table ? "{$field}s" : $field;
            if ($value === null || $value === '') {
                unset($conditions[$key]);
            } else {
                $conditions[$key] = $table ? [$value] : $value;
            }
            unset($data["condition_{$field}"]);
        }
        $data['parameters'] = $params ?: new \stdClass;
        $data['conditions'] = $conditions ?: new \stdClass;
        $this->checkMethod($data['calculation_method'] ?? $model->calculation_method, $params, $data['base_component_codes'] ?? $model?->base_component_codes ?? []);

        if (! $model) {
            $data['version'] = (int) PayrollRule::query()->where('payroll_component_id', $data['payroll_component_id'])->max('version') + 1;
            $data['status'] = 'draft';
            $data['created_by'] = $this->tenant()->userId();
        }

        return $data;
    }

    private static function codes(?string $value): array
    {
        return array_values(array_filter(array_map(fn ($c) => strtoupper(trim($c)), explode(',', (string) $value))));
    }

    /** « 0;100000;0 » puis « 100000;;15 » : de, à (vide = sans plafond), taux en %, montant fixe facultatif. */
    public static function parseBrackets(string $text): array
    {
        $brackets = [];
        foreach (preg_split('/\R/', trim($text)) as $n => $line) {
            if (trim($line) === '') {
                continue;
            }
            $parts = array_map('trim', preg_split('/[;|\t]/', $line));
            if (count($parts) < 3 || ! is_numeric($parts[0]) || ($parts[1] !== '' && ! is_numeric($parts[1])) || ! is_numeric($parts[2])
                || (isset($parts[3]) && $parts[3] !== '' && ! is_numeric($parts[3]))) {
                throw ApiException::make('validation_failed', 422, ['param_brackets' => [__('api.errors.invalid_bracket', ['line' => $n + 1])]]);
            }
            $brackets[] = array_filter(['from' => (float) $parts[0], 'to' => $parts[1] === '' ? null : (float) $parts[1],
                'rate' => (float) $parts[2], 'fixed' => isset($parts[3]) && $parts[3] !== '' ? (float) $parts[3] : null], fn ($v) => $v !== null);
        }

        return $brackets;
    }

    private function checkMethod(string $method, array $params, array $baseCodes): void
    {
        $error = fn (string $field, string $key = 'rule_parameter_missing') => throw ApiException::make('validation_failed', 422, [$field => [__("api.errors.{$key}")]]);
        match ($method) {
            'fixed_amount' => null,
            'percentage' => isset($params['rate']) ? null : $error('param_rate'),
            'bracket_scale' => ! empty($params['brackets']) ? null : $error('param_brackets'),
            'per_unit' => isset($params['unit_amount']) || isset($params['unit_base']) || ($params['quantity_source'] ?? 'manual') === 'manual' ? null : $error('param_unit_amount'),
            'formula' => isset($params['expression']) ? null : $error('param_expression'),
            default => null,
        };
        if ($method === 'formula') {
            try {
                Formula::variables((string) $params['expression']);
            } catch (InvalidArgumentException $e) {
                $error('param_expression', 'invalid_formula');
            }
        }
        foreach ([...$baseCodes, ...($params['unit_base'] ?? [])] as $code) {
            if (! in_array($code, ['GROSS', 'TAXABLE', 'CONTRIBUTORY'], true) && ! PayrollComponent::query()->where('code', $code)->exists()) {
                throw ApiException::make('validation_failed', 422, ['param_base' => [__('api.errors.unknown_component', ['code' => $code])]]);
            }
        }
    }

    /** Validation (RG011) : par une autre personne que l'auteur ; la règle devient applicable. */
    public function approve(string $id): JsonResponse
    {
        $this->authorize('payroll.configure');
        /** @var PayrollRule $rule */
        $rule = $this->find($id);
        if ($rule->status !== 'draft') {
            throw ApiException::make('invalid_transition', 409);
        }
        if ($rule->created_by === $this->tenant()->userId()) {
            throw ApiException::make('same_requester', 403);
        }
        try {
            // La version active précédente (mêmes conditions) est close la veille.
            PayrollRule::query()->where('payroll_component_id', $rule->payroll_component_id)->where('status', 'active')
                ->whereRaw('conditions = ?::jsonb', [$rule->getRawOriginal('conditions')])
                ->where('valid_from', '<', $rule->valid_from)->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $rule->valid_from))
                ->get()->each(fn (PayrollRule $old) => $old->update(['valid_to' => $rule->valid_from->copy()->subDay()->toDateString()]));
            $rule->update(['status' => 'active', 'approved_by' => $this->tenant()->userId(), 'approved_at' => now()]);
        } catch (QueryException $e) {
            throw ApiException::make('period_overlap', 409);
        }
        $this->audit()->log('approve', 'payroll_rules', $rule->id, newValues: ['version' => $rule->version]);

        return response()->json(['data' => $this->present($rule->fresh())]);
    }

    public function retire(Request $request, string $id): JsonResponse
    {
        $this->authorize('payroll.configure');
        $rule = $this->find($id);
        if ($rule->status !== 'active') {
            throw ApiException::make('invalid_transition', 409);
        }
        $data = $request->validate(['valid_to' => ['nullable', 'date', 'after_or_equal:'.$rule->valid_from->toDateString()]]);
        $rule->update(['status' => 'retired', 'valid_to' => $data['valid_to'] ?? $rule->valid_to?->toDateString() ?? now()->toDateString()]);
        $this->audit()->log('retire', 'payroll_rules', $rule->id);

        return response()->json(['data' => $this->present($rule->fresh())]);
    }

    /** Nouvelle version en brouillon, copie de la règle (à modifier puis valider). */
    public function newVersion(Request $request, string $id): JsonResponse
    {
        $this->authorize('payroll.configure');
        /** @var PayrollRule $rule */
        $rule = $this->find($id);
        $data = $request->validate(['valid_from' => ['required', 'date', 'after:'.$rule->valid_from->toDateString()]]);
        $copy = PayrollRule::create([
            'payroll_component_id' => $rule->payroll_component_id, 'calculation_method' => $rule->calculation_method,
            'parameters' => $rule->parameters ?: new \stdClass, 'conditions' => $rule->conditions ?: new \stdClass, 'base_component_codes' => $rule->base_component_codes,
            'calculation_sequence' => $rule->calculation_sequence, 'rounding_mode' => $rule->rounding_mode, 'legal_reference' => $rule->legal_reference,
            'valid_from' => $data['valid_from'], 'status' => 'draft', 'created_by' => $this->tenant()->userId(),
            'version' => (int) PayrollRule::query()->where('payroll_component_id', $rule->payroll_component_id)->max('version') + 1,
        ]);

        return response()->json(['data' => $this->present($copy->fresh())], 201);
    }

    protected function present(Model $r): array
    {
        /** @var PayrollRule $r */
        $p = $r->parameters ?? [];
        $c = $r->conditions ?? [];
        $out = [
            'id' => $r->id, 'payroll_component_id' => $r->payroll_component_id, 'payroll_component' => self::ref($r->component),
            'version' => $r->version, 'calculation_method' => $r->calculation_method, 'parameters' => $p, 'conditions' => $c,
            'base_component_codes' => $r->base_component_codes, 'calculation_sequence' => $r->calculation_sequence, 'rounding_mode' => $r->rounding_mode,
            'valid_from' => $r->valid_from?->toDateString(), 'valid_to' => $r->valid_to?->toDateString(), 'legal_reference' => $r->legal_reference,
            'status' => $r->status, 'approved_at' => $r->approved_at?->toIso8601String(), 'editable' => $r->status === 'draft',
            'can_approve' => $r->status === 'draft' && $r->created_by !== $this->tenant()->userId(),
            'param_base' => implode(', ', $r->base_component_codes ?? []), 'param_unit_base' => implode(', ', $p['unit_base'] ?? []),
            'param_brackets' => implode("\n", array_map(fn ($b) => ($b['from'] ?? 0).';'.($b['to'] ?? '').';'.($b['rate'] ?? 0).(isset($b['fixed']) ? ';'.$b['fixed'] : ''), $p['brackets'] ?? [])),
            'condition_sex' => $c['sex'] ?? null, 'condition_min_service_years' => $c['min_service_years'] ?? null,
            'label' => ($r->component?->code ?? '').' v'.$r->version,
        ];
        foreach (self::PARAMS as $key) {
            $out["param_{$key}"] = $p[$key] ?? null;
        }
        foreach (array_keys(self::CONDITIONS) as $field) {
            $out["condition_{$field}"] = $c["{$field}s"][0] ?? null;
        }

        return $out;
    }

    /** Aide à la saisie : variables disponibles pour les formules. */
    public function variables(): JsonResponse
    {
        $this->authorize('payroll.view');

        return response()->json(['data' => ['variables' => PayrollEngine::VARIABLES,
            'components' => PayrollComponent::query()->orderBy('code')->pluck('code')]]);
    }
}
