<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Modules\Core\Http\CrudController;
use App\Modules\Payroll\Models\PayrollComponent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Rubriques de paie et avantages (D-PAIE-2) : salaire de base, primes, indemnités, avantages
 * en nature, retenues, cotisations, impôts. Libellés bilingues repris sur les bulletins.
 */
class PayrollComponentController extends CrudController
{
    protected function model(): string
    {
        return PayrollComponent::class;
    }

    protected function table(): string
    {
        return 'payroll_components';
    }

    protected function viewPermission(): string
    {
        return 'payroll.view';
    }

    protected function managePermission(): string
    {
        return 'payroll.configure';
    }

    /** Les gestionnaires des avantages (M10) voient aussi la liste pour attribuer des éléments. */
    public function index(Request $request): JsonResponse
    {
        if (! Gate::allows('payroll.view') && Gate::allows('benefits.view')) {
            return response()->json(['data' => $this->query($request)->limit(500)->get()->map(fn ($c) => $this->present($c))->values()]);
        }

        return parent::index($request);
    }

    protected function query(Request $request): Builder
    {
        $request->validate(['component_type' => ['nullable', Rule::in(PayrollComponent::TYPES)]]);

        return PayrollComponent::query()
            ->when($request->query('component_type'), fn ($q, $t) => $q->where('component_type', $t))
            ->when($request->boolean('active_only'), fn ($q) => $q->where('is_active', true))
            ->orderBy('display_order')->orderBy('code');
    }

    protected function inUse(Model $model): bool
    {
        return DB::table('payroll_rules')->where('payroll_component_id', $model->getKey())->exists()
            || DB::table('payroll_calculations')->where('payroll_component_id', $model->getKey())->exists()
            || DB::table('employee_compensations')->where('payroll_component_id', $model->getKey())->exists();
    }

    protected function rules(?Model $model): array
    {
        $p = $model ? 'sometimes' : 'required';

        return [
            'component_type' => [$p, Rule::in(PayrollComponent::TYPES)],
            'is_taxable' => ['sometimes', 'boolean'],
            'is_contributory' => ['sometimes', 'boolean'],
            'is_recurring' => ['sometimes', 'boolean'],
            'affects_net' => ['sometimes', 'boolean'],
            'display_order' => ['sometimes', 'integer', 'between:0,9999'],
            'payslip_section' => ['sometimes', Rule::in(PayrollComponent::SECTIONS)],
            'accounting_code' => ['sometimes', 'nullable', 'string', 'max:30'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /** Valeurs cohérentes avec le type : section du bulletin et impact sur le net. */
    protected function prepare(array $data, ?Model $model): array
    {
        $type = $data['component_type'] ?? $model?->component_type;
        $defaults = match ($type) {
            'deduction', 'employee_contribution', 'tax', 'advance_recovery' => ['payslip_section' => 'deductions'],
            'employer_contribution' => ['payslip_section' => 'employer', 'affects_net' => false],
            'informational' => ['payslip_section' => 'info', 'affects_net' => false],
            default => ['payslip_section' => 'earnings'],
        };
        if (in_array($type, ['employer_contribution', 'informational'], true)) {
            $data['affects_net'] = false;
        }
        if (! array_key_exists('payslip_section', $data) && (! $model || array_key_exists('component_type', $data))) {
            $data['payslip_section'] = $defaults['payslip_section'];
        }

        return $data;
    }

    protected function present(Model $c): array
    {
        /** @var PayrollComponent $c */
        return ['id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'name_display' => $c->translate('name'),
            'component_type' => $c->component_type, 'is_taxable' => $c->is_taxable, 'is_contributory' => $c->is_contributory,
            'is_recurring' => $c->is_recurring, 'affects_net' => $c->affects_net, 'display_order' => $c->display_order,
            'payslip_section' => $c->payslip_section, 'accounting_code' => $c->accounting_code, 'is_active' => $c->is_active];
    }
}
