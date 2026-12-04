<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Reporting\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exports de données (contrôle des exports §8.11) : chaque export est inscrit au registre
 * data_exports et au journal d'audit. La liste nominative du personnel est une donnée sensible :
 * une justification est exigée. Le fichier (CSV, séparateur « ; », UTF-8) se télécharge une fois,
 * par l'auteur de la demande, dans les 15 minutes.
 */
class DataExportController extends Controller
{
    /** Type d'export => sensible ? */
    public const TYPES = ['workforce' => false, 'positions' => false, 'attendance' => false, 'retirements' => false, 'directory' => true];

    private const TTL_MINUTES = 15;

    /** Résolu à chaque requête : le contexte d'institution est propre à la requête. */
    private function reports(): ReportService
    {
        return app(ReportService::class);
    }

    /** Registre des exports de l'institution. */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('reports.export');
        $rows = DB::table('data_exports as x')->leftJoin('users as u', 'u.id', '=', 'x.user_id')
            ->where('x.organization_id', $this->tenant()->organizationId())->orderByDesc('x.created_at')->limit(200)
            ->get(['x.id', 'x.export_type', 'x.format', 'x.filters', 'x.row_count', 'x.contains_sensitive', 'x.justification', 'x.created_at', 'x.expires_at', 'u.display_name']);

        return response()->json(['data' => $rows->map(fn ($r) => [
            'id' => $r->id, 'export_type' => $r->export_type, 'format' => $r->format, 'filters' => json_decode((string) $r->filters, true),
            'row_count' => $r->row_count, 'contains_sensitive' => (bool) $r->contains_sensitive, 'justification' => $r->justification,
            'user' => $r->display_name, 'created_at' => $r->created_at, 'expires_at' => $r->expires_at,
        ])->values()]);
    }

    /** Demande d'export : enregistrée au registre, téléchargeable ensuite par son auteur. */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('reports.export');
        $data = $request->validate([
            'export_type' => ['required', Rule::in(array_keys(self::TYPES))],
            'month' => ['nullable', 'date_format:Y-m'],
            'justification' => ['nullable', 'string', 'max:1000'],
        ]);
        $sensitive = self::TYPES[$data['export_type']];
        if ($sensitive && blank($data['justification'] ?? null)) {
            throw ValidationException::withMessages(['justification' => __('api.errors.export_justification_required')]);
        }
        $filters = array_filter(['month' => $data['export_type'] === 'attendance' ? ($data['month'] ?? now()->format('Y-m')) : null]);
        $id = (string) Str::uuid7();
        DB::table('data_exports')->insert([
            'id' => $id, 'organization_id' => $this->tenant()->organizationId(), 'user_id' => $this->tenant()->userId(),
            'export_type' => $data['export_type'], 'format' => 'csv', 'filters' => json_encode((object) $filters),
            'contains_sensitive' => $sensitive, 'justification' => $data['justification'] ?? null,
            'created_at' => now(), 'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);
        $this->audit()->log('export', 'data_exports', $id, sensitive: $sensitive, justification: $data['justification'] ?? null,
            newValues: ['export_type' => $data['export_type']] + $filters);

        return response()->json(['data' => ['id' => $id, 'download_path' => "/data-exports/{$id}/download"]], 201);
    }

    /** Fichier CSV d'un export demandé par le compte connecté, avant expiration. */
    public function download(string $id): StreamedResponse
    {
        $this->authorize('reports.export');
        $export = Str::isUuid($id) ? DB::table('data_exports')->where('organization_id', $this->tenant()->organizationId())->where('id', $id)->first() : null;
        if (! $export || $export->user_id !== $this->tenant()->userId()) {
            throw ApiException::make('not_found', 404);
        }
        if ($export->row_count !== null || now()->greaterThan($export->expires_at)) {
            throw ApiException::make('export_expired', 410);
        }
        $filters = json_decode((string) $export->filters, true) ?: [];
        $lines = $this->rows($export->export_type, $filters);
        DB::table('data_exports')->where('id', $id)->update(['row_count' => max(count($lines) - 1, 0)]);
        $csv = "\u{FEFF}".implode("\n", array_map(fn ($l) => implode(';', array_map(fn ($v) => '"'.str_replace('"', '""', (string) $v).'"', $l)), $lines))."\n";
        $name = $export->export_type.'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(fn () => print ($csv), $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Lignes du fichier, en-tête compris (en-têtes dans la langue de la requête). */
    private function rows(string $type, array $filters): array
    {
        $locale = app()->getLocale();
        $h = fn (string $key) => __("api.exports.columns.{$key}");
        switch ($type) {
            case 'workforce':
                $lines = [[$h('dimension'), $h('label'), $h('headcount'), $h('women'), $h('share')]];
                foreach (array_keys(ReportService::DIMENSIONS) as $d) {
                    foreach ($this->reports()->workforce($d, $locale) as $r) {
                        $lines[] = [__("api.exports.dimensions.{$d}"), $r['label'] ?? '—', $r['headcount'], $r['women'], $r['share']];
                    }
                }

                return $lines;
            case 'positions':
                return [[$h('code'), $h('position'), $h('department'), $h('budgeted'), $h('occupied'), $h('vacancies')],
                    ...array_map(fn ($r) => [$r['code'], $r['title'], $r['department'], $r['budgeted_headcount'], $r['occupied'], $r['vacancies']], $this->reports()->positions($locale))];
            case 'attendance':
                return [[$h('month'), $h('department'), $h('employees'), $h('days_present'), $h('days_late'), $h('days_absent'), $h('absenteeism_rate'), $h('overtime_minutes')],
                    ...array_map(fn ($r) => [$filters['month'], $r['department'], $r['employees'], $r['days_present'], $r['days_late'], $r['days_absent'], $r['absenteeism_rate'], $r['overtime_minutes']],
                        $this->reports()->attendance($filters['month'], $locale))];
            case 'retirements':
                $r = $this->reports()->retirements();
                $lines = [[$h('year'), $h('kind'), $h('count')]];
                foreach ($r['forecast'] as $year => $n) {
                    $lines[] = [$year, __('api.exports.forecast'), $n];
                }
                foreach ($r['exits'] as $e) {
                    $lines[] = [$e['year'], __("api.exports.exit_types.{$e['exit_type']}"), $e['count']];
                }

                return $lines;
            default:
                return [[$h('employee_number'), $h('last_name'), $h('first_name'), $h('sex'), $h('birth_date'), $h('hire_date'), $h('status'), $h('department'), $h('position')],
                    ...array_map(fn ($r) => array_values($r), $this->reports()->directory($locale))];
        }
    }
}
