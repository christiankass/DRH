<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Organization\Services\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Indicateurs de pilotage (M17), calculés à partir des vues v_* en security_invoker : chaque
 * chiffre respecte la RLS de l'institution active. Aucun seuil officiel n'est codé : les
 * prévisions de retraite et les alertes de contrats suivent les paramètres de l'institution.
 */
class ReportService
{
    /** Dimensions des effectifs : colonne de v_employee_directory => table des libellés. */
    public const DIMENSIONS = [
        'department' => ['department_id', 'departments', 'name'],
        'province' => ['province_id', 'provinces', 'name'],
        'job_category' => ['job_category_id', 'job_categories', 'name'],
        'contract_type' => ['contract_type_id', 'contract_types', 'name'],
        'sex' => ['sex', null, null],
        'lifecycle_status' => ['lifecycle_status', null, null],
    ];

    public function __construct(private readonly TenantContext $tenant, private readonly Settings $settings) {}

    private function org(): string
    {
        return $this->tenant->organizationId();
    }

    /** Indicateurs clés de l'institution (tableau de bord). */
    public function overview(): array
    {
        $org = $this->org();
        $today = CarbonImmutable::today()->toDateString();
        $dir = DB::table('v_employee_directory')->where('organization_id', $org)->whereIn('lifecycle_status', ['active', 'suspended']);
        $headcount = (clone $dir)->count();
        $women = (clone $dir)->where('sex', 'F')->count();
        $warningDays = $this->settings->get('contracts.expiry_warning_days');

        return [
            'headcount' => $headcount,
            'women' => $women,
            'women_rate' => $headcount ? round(100 * $women / $headcount, 1) : null,
            'pre_hire' => DB::table('employees')->where('organization_id', $org)->whereNull('deleted_at')->where('lifecycle_status', 'pre_hire')->count(),
            'vacancies' => (int) DB::table('v_position_occupancy')->where('organization_id', $org)->sum('vacancies'),
            'budgeted_positions' => (int) DB::table('v_position_occupancy')->where('organization_id', $org)->sum('budgeted_headcount'),
            'on_leave_today' => DB::table('leave_requests')->where('organization_id', $org)->where('status', 'approved')
                ->where('start_date', '<=', $today)->where('end_date', '>=', $today)
                ->where(fn ($q) => $q->whereNull('actual_return_date')->orWhere('actual_return_date', '>', $today))->distinct()->count('employee_id'),
            'on_mission_today' => DB::table('mission_participants as p')->join('missions as m', 'm.id', '=', 'p.mission_id')
                ->where('m.organization_id', $org)->whereIn('m.status', ['approved', 'in_progress'])
                ->where('m.departure_date', '<=', $today)->where('m.return_date', '>=', $today)->distinct()->count('p.employee_id'),
            'pending_leave_requests' => DB::table('leave_requests')->where('organization_id', $org)->whereIn('status', ['submitted', 'in_review'])->count(),
            'pending_missions' => DB::table('missions')->where('organization_id', $org)->where('status', 'submitted')->count(),
            'trainings_in_progress' => DB::table('training_sessions')->where('organization_id', $org)->where('status', 'in_progress')->count(),
            'open_offers' => DB::table('recruitment_offers')->where('organization_id', $org)->where('status', 'open')->count(),
            'contracts_expiring' => $warningDays === null ? null : DB::table('employment_contracts')->where('organization_id', $org)
                ->where('status', 'active')->whereNotNull('end_date')->whereBetween('end_date', [$today, CarbonImmutable::today()->addDays((int) $warningDays)->toDateString()])->count(),
            'contracts_warning_days' => $warningDays === null ? null : (int) $warningDays,
            'missing_documents' => DB::table('v_missing_required_documents')->where('organization_id', $org)->distinct()->count('employee_id'),
            'exits_this_year' => DB::table('employee_exits')->where('organization_id', $org)->whereNotIn('status', ['cancelled', 'initiated'])
                ->whereYear('effective_date', now()->year)->count(),
        ];
    }

    /** Effectifs par dimension (agents actifs et suspendus), libellés dans la langue demandée. */
    public function workforce(string $dimension, ?string $locale = null): array
    {
        [$column, $table, $label] = self::DIMENSIONS[$dimension];
        $rows = DB::table('v_employee_directory')->where('organization_id', $this->org())
            ->when($dimension !== 'lifecycle_status', fn ($q) => $q->whereIn('lifecycle_status', ['active', 'suspended']))
            ->selectRaw("{$column} as key, count(*) as headcount, count(*) filter (where sex = 'F') as women")
            ->groupBy($column)->orderByDesc('headcount')->get();
        $labels = $table ? DB::table($table)->whereIn('id', $rows->pluck('key')->filter())->pluck($label, 'id') : collect();
        $total = $rows->sum('headcount');

        return $rows->map(fn ($r) => [
            'key' => $r->key,
            'label' => $table ? ($r->key ? I18nText::resolve(json_decode((string) $labels[$r->key], true), $locale) : null) : $r->key,
            'headcount' => (int) $r->headcount, 'women' => (int) $r->women,
            'share' => $total ? round(100 * $r->headcount / $total, 1) : 0.0,
        ])->values()->all();
    }

    /** Pyramide des âges par tranche de 5 ans et par sexe (calcul factuel sur la date de naissance). */
    public function ageBands(): array
    {
        $rows = DB::table('v_employee_directory')->where('organization_id', $this->org())->whereIn('lifecycle_status', ['active', 'suspended'])
            ->whereNotNull('birth_date')
            ->selectRaw('(extract(year from age(current_date, birth_date))::int / 5) * 5 as band, sex, count(*) as n')
            ->groupBy('band', 'sex')->orderBy('band')->get();
        $bands = [];
        foreach ($rows as $r) {
            $bands[$r->band] ??= ['from' => (int) $r->band, 'to' => (int) $r->band + 4, 'F' => 0, 'M' => 0];
            $bands[$r->band][$r->sex === 'F' ? 'F' : 'M'] += (int) $r->n;
        }

        return array_values($bands);
    }

    /** Postes budgétisés, occupés, vacants. */
    public function positions(?string $locale = null, bool $vacantOnly = false): array
    {
        $rows = DB::table('v_position_occupancy as v')->leftJoin('departments as d', 'd.id', '=', 'v.department_id')
            ->where('v.organization_id', $this->org())->when($vacantOnly, fn ($q) => $q->where('v.vacancies', '>', 0))
            ->orderByDesc('v.vacancies')->orderBy('v.code')->limit(2000)
            ->get(['v.position_id', 'v.code', 'v.title', 'v.budgeted_headcount', 'v.occupied', 'v.vacancies', 'd.name as department']);

        return $rows->map(fn ($r) => [
            'position_id' => $r->position_id, 'code' => $r->code, 'title' => I18nText::resolve(json_decode((string) $r->title, true), $locale),
            'department' => $r->department ? I18nText::resolve(json_decode((string) $r->department, true), $locale) : null,
            'budgeted_headcount' => (int) $r->budgeted_headcount, 'occupied' => (int) $r->occupied, 'vacancies' => (int) $r->vacancies,
        ])->all();
    }

    /** Présences d'un mois par unité (agrégat de v_attendance_monthly). */
    public function attendance(string $month, ?string $locale = null): array
    {
        $rows = DB::table('v_attendance_monthly as a')
            ->leftJoin('v_current_assignments as ca', 'ca.employee_id', '=', 'a.employee_id')
            ->leftJoin('departments as d', 'd.id', '=', 'ca.department_id')
            ->where('a.organization_id', $this->org())->where('a.month', $month.'-01')
            ->groupBy('ca.department_id', 'd.name')
            ->selectRaw('ca.department_id, d.name as department, count(*) as employees, sum(a.days_present) as days_present, sum(a.days_late) as days_late,
                sum(a.days_absent) as days_absent, sum(a.days_expected) as days_expected, sum(a.late_minutes) as late_minutes, sum(a.overtime_minutes) as overtime_minutes')
            ->orderBy('d.name')->get();

        return $rows->map(fn ($r) => [
            'department_id' => $r->department_id,
            'department' => $r->department ? I18nText::resolve(json_decode((string) $r->department, true), $locale) : null,
            'employees' => (int) $r->employees, 'days_present' => (int) $r->days_present, 'days_late' => (int) $r->days_late,
            'days_absent' => (int) $r->days_absent, 'days_expected' => (int) $r->days_expected,
            'late_minutes' => (int) $r->late_minutes, 'overtime_minutes' => (int) $r->overtime_minutes,
            'absenteeism_rate' => ($d = $r->days_present + $r->days_absent) > 0 ? round(100 * $r->days_absent / $d, 1) : null,
        ])->all();
    }

    /** Départs à la retraite prévus par année (âge limite ou durée de carrière paramétrés) et départs effectifs par type. */
    public function retirements(int $years = 5): array
    {
        $org = $this->org();
        $ageLimit = $this->settings->get('retirement.age_limit');
        $maxYears = $this->settings->get('retirement.max_service_years');
        $forecast = $ageLimit === null && $maxYears === null ? [] : DB::table('v_retirement_forecast')->where('organization_id', $org)
            ->where('projected_retirement_date', '<', now()->startOfYear()->addYears($years)->toDateString())
            ->selectRaw('greatest(extract(year from projected_retirement_date)::int, extract(year from current_date)::int) as year, count(*) as n')
            ->groupBy('year')->orderBy('year')->pluck('n', 'year')->map(fn ($n) => (int) $n)->all();
        $exits = DB::table('employee_exits')->where('organization_id', $org)->whereNotIn('status', ['cancelled'])
            ->where('effective_date', '>=', now()->subYears($years - 1)->startOfYear()->toDateString())
            ->selectRaw('extract(year from effective_date)::int as year, exit_type, count(*) as n')->groupBy('year', 'exit_type')->orderBy('year')->get()
            ->map(fn ($r) => ['year' => (int) $r->year, 'exit_type' => $r->exit_type, 'count' => (int) $r->n])->all();

        return ['age_limit' => $ageLimit === null ? null : (int) $ageLimit,
            'max_service_years' => $maxYears === null ? null : (int) $maxYears, 'forecast' => $forecast, 'exits' => $exits];
    }

    /** Liste nominative du personnel (export sensible : justification exigée). */
    public function directory(?string $locale = null): array
    {
        $fr = ($locale ?? app()->getLocale()) === 'fr';

        return DB::table('v_employee_directory')->where('organization_id', $this->org())->whereIn('lifecycle_status', ['pre_hire', 'active', 'suspended'])
            ->orderBy('last_name')->orderBy('first_name')->limit(50000)->get()
            ->map(fn ($r) => [
                'employee_number' => $r->employee_number, 'last_name' => $r->last_name, 'first_name' => $r->first_name, 'sex' => $r->sex,
                'birth_date' => $r->birth_date, 'hire_date' => $r->hire_date, 'lifecycle_status' => __("api.exports.statuses.{$r->lifecycle_status}"),
                'department' => $fr ? ($r->department_name_fr ?? $r->department_name_en) : ($r->department_name_en ?? $r->department_name_fr),
                'position' => $fr ? ($r->position_title_fr ?? $r->position_title_en) : ($r->position_title_en ?? $r->position_title_fr),
            ])->all();
    }
}
