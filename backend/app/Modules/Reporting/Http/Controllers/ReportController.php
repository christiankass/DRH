<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reporting\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Tableaux de bord (M17) : indicateurs, effectifs, postes, présences, départs. */
class ReportController extends Controller
{
    /** Résolu à chaque requête : le contexte d'institution est propre à la requête. */
    private function reports(): ReportService
    {
        return app(ReportService::class);
    }

    public function overview(): JsonResponse
    {
        $this->authorize('reports.view');

        return response()->json(['data' => $this->reports()->overview()]);
    }

    public function workforce(Request $request): JsonResponse
    {
        $this->authorize('reports.view');
        $data = $request->validate(['dimension' => ['nullable', Rule::in(array_keys(ReportService::DIMENSIONS))]]);
        $dimensions = isset($data['dimension']) ? [$data['dimension']] : array_keys(ReportService::DIMENSIONS);
        $locale = app()->getLocale();

        return response()->json(['data' => array_combine($dimensions, array_map(fn ($d) => $this->reports()->workforce($d, $locale), $dimensions))
            + ['age_bands' => $this->reports()->ageBands()]]);
    }

    public function positions(Request $request): JsonResponse
    {
        $this->authorize('reports.view');
        $data = $request->validate(['vacant_only' => ['nullable', 'boolean']]);
        $rows = $this->reports()->positions(app()->getLocale(), (bool) ($data['vacant_only'] ?? false));

        return response()->json(['data' => $rows, 'meta' => ['budgeted' => array_sum(array_column($rows, 'budgeted_headcount')),
            'occupied' => array_sum(array_column($rows, 'occupied')), 'vacancies' => array_sum(array_column($rows, 'vacancies'))]]);
    }

    public function attendance(Request $request): JsonResponse
    {
        $this->authorize('reports.view');
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = $data['month'] ?? now()->format('Y-m');

        return response()->json(['data' => $this->reports()->attendance($month, app()->getLocale()), 'meta' => ['month' => $month]]);
    }

    public function retirements(Request $request): JsonResponse
    {
        $this->authorize('reports.view');
        $data = $request->validate(['years' => ['nullable', 'integer', 'min:1', 'max:20']]);

        return response()->json(['data' => $this->reports()->retirements((int) ($data['years'] ?? 5))]);
    }
}
