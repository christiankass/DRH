<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Organization\Reference\RdcOfficialRules;
use App\Modules\Organization\Services\RdcDefaults;
use App\Modules\Organization\Services\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Paramètres de l'institution (M01) versionnés dans le temps : une nouvelle valeur ferme la
 * précédente la veille de sa date d'effet. Le paramétrage tiré des textes officiels de la RDC se
 * consulte et se charge à la demande (rdcDefaults / applyRdcDefaults), sans écraser l'existant.
 */
class SettingController extends Controller
{
    public function index(): JsonResponse
    {
        $this->authorize('settings.manage');
        $rows = DB::table('organization_settings')->where('organization_id', $this->tenant()->organizationId())
            ->orderBy('key')->orderByDesc('valid_from')->get();
        $today = now()->toDateString();

        return response()->json([
            'data' => collect(Settings::KNOWN)->map(function ($def, $key) use ($rows, $today) {
                $history = $rows->where('key', $key)->values();
                $current = $history->first(fn ($r) => $r->valid_from <= $today && ($r->valid_to === null || $r->valid_to >= $today));

                return [
                    'key' => $key,
                    'type' => $def['type'],
                    'module' => $def['module'],
                    'value' => $current ? json_decode($current->value, true) : null,
                    'valid_from' => $current?->valid_from,
                    'history' => $history->map(fn ($r) => ['value' => json_decode($r->value, true), 'valid_from' => $r->valid_from,
                        'valid_to' => $r->valid_to, 'description' => $r->description])->values(),
                ];
            })->values(),
        ]);
    }

    public function update(Request $request, string $key, Settings $settings): JsonResponse
    {
        $this->authorize('settings.manage');
        abort_unless(array_key_exists($key, Settings::KNOWN), 404);
        $type = Settings::KNOWN[$key]['type'];
        $data = $request->validate([
            'value' => match ($type) {
                'integer' => ['present', 'nullable', 'integer', 'min:0', 'max:100000'],
                'decimal' => ['present', 'nullable', 'numeric', 'min:0'],
                'boolean' => ['present', 'nullable', 'boolean'],
                'time' => ['present', 'nullable', 'date_format:H:i'],
                'locale' => ['present', 'nullable', Rule::in(config('sigrh.locales'))],
                default => ['present', 'nullable', 'string', 'max:255'],
            },
            'valid_from' => ['nullable', 'date'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);
        $value = $data['value'];
        if ($value !== null) {
            $value = match ($type) {
                'integer' => (int) $value, 'decimal' => (float) $value, 'boolean' => (bool) $value, default => $value
            };
        }
        $settings->set($key, $value, $data['valid_from'] ?? now()->toDateString(), $data['description'] ?? null);
        $this->audit()->log('update', 'organization_settings', $key, newValues: ['value' => $value]);

        return $this->index();
    }

    /** Paramétrage de référence RDC : valeurs, sources, dates et statut (confirmé ou à vérifier). */
    public function rdcDefaults(): JsonResponse
    {
        $this->authorize('settings.manage');

        return response()->json(['data' => RdcOfficialRules::catalog()]);
    }

    /** Charge le paramétrage de référence RDC dans l'institution (non destructif, règles de paie en brouillon). */
    public function applyRdcDefaults(RdcDefaults $defaults): JsonResponse
    {
        $this->authorize('settings.manage');
        $report = $defaults->apply();
        $this->audit()->log('apply_rdc_defaults', 'organization_settings', null, newValues: $report);

        return response()->json(['data' => $report]);
    }
}
