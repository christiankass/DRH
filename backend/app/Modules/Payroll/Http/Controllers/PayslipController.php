<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Payroll\Models\PayrollRunItem;
use App\Modules\Payroll\Models\Payslip;
use App\Modules\Payroll\Services\PayrollEngine;
use App\Modules\Workflow\Services\WorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Détail d'une ligne de paie et bulletins (FR/EN). Le bulletin s'affiche à partir des lignes
 * figées du calcul ; l'agent consulte ses bulletins publiés depuis son portail.
 */
class PayslipController extends Controller
{
    public static function itemSummary(PayrollRunItem $i): array
    {
        return ['id' => $i->id, 'employee' => $i->employee?->summary(), 'employee_id' => $i->employee_id, 'currency' => $i->currency,
            'gross_amount' => $i->gross_amount, 'total_deductions' => $i->total_deductions, 'total_employee_contributions' => $i->total_employee_contributions,
            'total_taxes' => $i->total_taxes, 'net_amount' => $i->net_amount, 'total_employer_contributions' => $i->total_employer_contributions,
            'worked_days' => $i->worked_days, 'previous_net_amount' => $i->previous_net_amount, 'anomaly_flags' => $i->anomaly_flags ?? [],
            'status' => $i->status];
    }

    public function item(string $id): JsonResponse
    {
        $this->authorize('payroll.view');
        $item = $this->findItem($id);
        $this->audit()->log('view', 'payroll_run_items', $item->id, sensitive: true);

        return response()->json(['data' => self::payslip($item, app()->getLocale())]);
    }

    /** Retrait d'un agent de l'exécution (dossier incomplet, anomalie à corriger) ou réintégration. */
    public function exclude(Request $request, string $id, PayrollEngine $engine): JsonResponse
    {
        return $this->toggle($request, $id, true, $engine);
    }

    public function include(Request $request, string $id, PayrollEngine $engine): JsonResponse
    {
        return $this->toggle($request, $id, false, $engine);
    }

    private function toggle(Request $request, string $id, bool $exclude, PayrollEngine $engine): JsonResponse
    {
        $this->authorize('payroll.prepare');
        $item = $this->findItem($id);
        $data = $request->validate(['comment' => [$exclude ? 'required' : 'nullable', 'string', 'max:2000']]);
        if (! in_array($item->run->status, ['calculated'], true) || ($exclude ? $item->status === 'excluded' : $item->status !== 'excluded')) {
            throw ApiException::make('invalid_transition', 409);
        }
        $item->update(['status' => $exclude ? 'excluded' : ($item->anomaly_flags ? 'flagged' : 'calculated')]);
        $engine->refreshTotals($item->run);
        $this->audit()->log($exclude ? 'exclude' : 'include', 'payroll_run_items', $item->id, newValues: $data);

        return response()->json(['data' => self::payslip($item->fresh(), app()->getLocale())]);
    }

    public function show(string $id): JsonResponse
    {
        $this->authorize('payroll.view');
        $payslip = $this->findPayslip($id);
        $this->audit()->log('view', 'payslips', $payslip->id, sensitive: true);

        return response()->json(['data' => self::payslip($payslip->item, $payslip->language, $payslip)]);
    }

    /** Portail agent : bulletins publiés, dans la langue de l'interface. */
    public function mine(Request $request): JsonResponse
    {
        $employee = app(WorkflowService::class)->ownEmployeeId();
        if (! $employee) {
            throw ApiException::make('no_employee_record', 403);
        }
        $locale = app()->getLocale();
        $rows = DB::table('payslips as s')->join('payroll_run_items as i', 'i.id', '=', 's.payroll_run_item_id')
            ->join('payroll_runs as r', 'r.id', '=', 'i.payroll_run_id')->join('payroll_periods as p', 'p.id', '=', 'r.payroll_period_id')
            ->where('i.employee_id', $employee)->where('s.is_published_to_employee', true)->where('s.language', $locale)
            ->orderByDesc('p.period_end')->orderByDesc('r.run_number')->limit(120)
            ->get(['s.id', 's.payslip_number', 's.issued_at', 'p.code as period_code', 'r.run_type', 'i.net_amount', 'i.gross_amount', 'i.currency']);

        return response()->json(['data' => $rows->map(fn ($r) => ['id' => $r->id, 'payslip_number' => $r->payslip_number, 'period' => $r->period_code,
            'run_type' => $r->run_type, 'gross_amount' => (float) $r->gross_amount, 'net_amount' => (float) $r->net_amount, 'currency' => $r->currency,
            'issued_at' => $r->issued_at])->values()]);
    }

    public function showMine(string $id): JsonResponse
    {
        $payslip = $this->findPayslip($id);
        if (! $payslip->is_published_to_employee || $payslip->item->employee_id !== app(WorkflowService::class)->ownEmployeeId()) {
            throw ApiException::make('not_found', 404);
        }

        return response()->json(['data' => self::payslip($payslip->item, $payslip->language, $payslip)]);
    }

    private function findItem(string $id): PayrollRunItem
    {
        if (! Str::isUuid($id)) {
            throw ApiException::make('not_found', 404);
        }

        return PayrollRunItem::query()->with(['run.period', 'employee.person', 'lines'])->findOrFail($id);
    }

    private function findPayslip(string $id): Payslip
    {
        if (! Str::isUuid($id)) {
            throw ApiException::make('not_found', 404);
        }

        return Payslip::query()->with(['item.run.period', 'item.employee.person', 'item.lines'])->findOrFail($id);
    }

    /** Contenu du bulletin : identité, période, lignes par section, totaux, mode de paiement masqué. */
    public static function payslip(PayrollRunItem $item, string $language, ?Payslip $payslip = null): array
    {
        $item->loadMissing(['run.period', 'employee.person', 'lines']);
        $org = DB::table('organizations')->where('id', $item->organization_id)->first(['code', 'name', 'default_currency']);
        $sections = DB::table('payroll_components')->whereIn('id', $item->lines->pluck('payroll_component_id'))->pluck('payslip_section', 'id');
        $context = DB::table('v_employee_directory')->where('employee_id', $item->employee_id)->first();
        $grade = DB::table('employee_grades as g')->join('job_grades as j', 'j.id', '=', 'g.job_grade_id')->where('g.employee_id', $item->employee_id)
            ->where('g.start_date', '<=', $item->run->period->period_end)->orderByDesc('g.start_date')->first(['j.code', 'j.name', 'g.step']);
        $method = DB::table('employee_payment_methods')->where('employee_id', $item->employee_id)->where('is_default', true)->whereNull('valid_to')
            ->first(['method', 'provider_name', 'account_number_last4']);
        $number = $payslip?->payslip_number ?? DB::table('payslips')->where('payroll_run_item_id', $item->id)->value('payslip_number');

        $lines = $item->lines->sortBy(fn ($l) => sprintf('%05d-%s', $l->calculation_sequence, $l->component_code))->map(fn ($l) => [
            'component_code' => $l->component_code, 'component_type' => $l->component_type, 'section' => $sections[$l->payroll_component_id] ?? 'info',
            'label' => I18nText::resolve($l->label, $language), 'base_amount' => $l->base_amount, 'rate' => $l->rate, 'quantity' => $l->quantity,
            'amount' => $l->amount, 'original_amount' => $l->original_amount, 'original_currency' => $l->original_currency,
            'rule_version' => $l->rule_snapshot['version'] ?? null, 'method' => $l->rule_snapshot['method'] ?? null, 'details' => $l->details,
        ])->values();

        return [
            'id' => $item->id, 'payslip_id' => $payslip?->id, 'payslip_number' => $number, 'language' => $language,
            'organization' => ['code' => $org->code, 'name' => I18nText::resolve(json_decode($org->name, true), $language)],
            'period' => ['code' => $item->run->period->code, 'period_start' => $item->run->period->period_start->toDateString(),
                'period_end' => $item->run->period->period_end->toDateString(), 'payment_date' => $item->run->period->payment_date?->toDateString()],
            'run' => ['id' => $item->run->id, 'run_number' => $item->run->run_number, 'run_type' => $item->run->run_type, 'status' => $item->run->status],
            'employee' => $item->employee?->summary() + [
                'department' => $context ? ($language === 'en' ? $context->department_name_en : $context->department_name_fr) : null,
                'position' => $context ? ($language === 'en' ? $context->position_title_en : $context->position_title_fr) : null,
                'grade' => $grade ? trim($grade->code.' '.I18nText::resolve(json_decode($grade->name, true), $language)) : null,
                'step' => $grade?->step, 'hire_date' => $context?->hire_date,
            ],
            'lines' => $lines, 'currency' => $item->currency, 'worked_days' => $item->worked_days,
            'totals' => ['gross' => $item->gross_amount, 'deductions' => $item->total_deductions, 'employee_contributions' => $item->total_employee_contributions,
                'taxes' => $item->total_taxes, 'net' => $item->net_amount, 'employer_contributions' => $item->total_employer_contributions],
            'payment_method' => $method ? ['method' => $method->method, 'provider_name' => $method->provider_name,
                'account' => $method->account_number_last4 ? '•••• '.$method->account_number_last4 : null] : null,
            'anomaly_flags' => $item->anomaly_flags ?? [], 'status' => $item->status, 'previous_net_amount' => $item->previous_net_amount,
            'can_toggle' => $item->run->status === 'calculated',
        ];
    }
}
