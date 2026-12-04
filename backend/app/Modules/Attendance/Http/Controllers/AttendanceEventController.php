<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Models\AttendanceAdjustment;
use App\Modules\Attendance\Models\AttendanceEvent;
use App\Modules\Attendance\Services\AttendanceEngine;
use App\Modules\Core\Exceptions\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Ramsey\Uuid\Uuid;

/**
 * Pointages bruts (RG006) : consultation, saisie manuelle justifiée (T06) et import de fichier.
 * Aucune route de modification ni de suppression : une erreur se corrige par une demande de
 * correction (attendance_adjustments). La collecte des terminaux passe par les serveurs Edge.
 */
class AttendanceEventController extends Controller
{
    /** Espace de noms des identifiants d'import : une même ligne réimportée garde le même identifiant. */
    private const IMPORT_NAMESPACE = '4f1c6f8e-2b7a-4c55-9a51-6d7e0c3b9a10';

    public function index(Request $request): JsonResponse
    {
        $this->authorize('attendance.view');
        $request->validate([
            'employee_id' => ['nullable', 'uuid'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'],
            'validation_status' => ['nullable', Rule::in(AttendanceEvent::VALIDATION)], 'capture_method' => ['nullable', Rule::in(AttendanceEvent::METHODS)],
            'attendance_device_id' => ['nullable', 'uuid'],
        ]);
        $tz = app(AttendanceEngine::class)->timezone();
        $page = AttendanceEvent::query()->with(['employee.person', 'device', 'site'])
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('validation_status'), fn ($q, $s) => $q->where('validation_status', $s))
            ->when($request->query('capture_method'), fn ($q, $m) => $q->where('capture_method', $m))
            ->when($request->query('attendance_device_id'), fn ($q, $id) => $q->where('attendance_device_id', $id))
            ->when($request->query('from'), fn ($q, $d) => $q->where('occurred_at', '>=', CarbonImmutable::parse($d, $tz)->startOfDay()))
            ->when($request->query('to'), fn ($q, $d) => $q->where('occurred_at', '<=', CarbonImmutable::parse($d, $tz)->endOfDay()))
            ->orderByDesc('occurred_at')->paginate(min(max((int) $request->query('per_page', 50), 1), 500));

        return response()->json([
            'data' => $page->getCollection()->map(fn ($e) => $this->present($e))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $this->authorize('attendance.view');

        return response()->json(['data' => $this->present($this->find($id))]);
    }

    /** Saisie manuelle : auteur et justification obligatoires, journalisée. */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('attendance.adjust');
        $data = $request->validate([
            'employee_id' => ['required', 'uuid', Rule::exists('employees', 'id')->where('organization_id', $this->tenant()->organizationId())->whereNull('deleted_at')],
            'event_type' => ['required', Rule::in(AttendanceEvent::TYPES)],
            'occurred_at' => ['required', 'date'],
            'site_id' => ['nullable', 'uuid', Rule::exists('sites', 'id')->where('organization_id', $this->tenant()->organizationId())],
            'justification' => ['required', 'string', 'min:3', 'max:2000'],
        ]);
        $data['occurred_at'] = app(AttendanceEngine::class)->toUtc($data['occurred_at']);
        if (CarbonImmutable::parse($data['occurred_at'])->isFuture()) {
            throw ApiException::make('validation_failed', 422, ['occurred_at' => [__('api.errors.future_time')]]);
        }
        $event = $this->record($data + ['capture_method' => 'manual', 'entered_by' => $this->tenant()->userId()]);
        $this->audit()->log('create', 'attendance_events', $event->id, newValues: ['capture_method' => 'manual', 'employee_id' => $event->employee_id]);

        return response()->json(['data' => $this->present($event->fresh())], 201);
    }

    /**
     * Import d'un fichier CSV (séparateur « ; » ou « , ») : matricule ou identifiant de terminal,
     * type, date et heure. L'identifiant de chaque pointage est dérivé de la ligne : réimporter le
     * même fichier ne crée pas de doublon.
     */
    public function import(Request $request): JsonResponse
    {
        $this->authorize('attendance.adjust');
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:csv,txt']]);
        $file = $request->file('file');
        $content = (string) file_get_contents($file->getRealPath());
        $reference = Str::limit($file->getClientOriginalName(), 60, '').'#'.substr(hash('sha256', $content), 0, 12);
        $tz = app(AttendanceEngine::class)->timezone();
        $lines = preg_split('/\r\n|\n|\r/', trim($content));
        $delimiter = str_contains($lines[0] ?? '', ';') ? ';' : ',';
        $header = array_map(fn ($h) => strtolower(trim($h)), str_getcsv(array_shift($lines) ?? '', $delimiter));
        $numbers = DB::table('employees')->whereNull('deleted_at')->pluck('id', 'employee_number');
        $result = ['imported' => 0, 'duplicates' => 0, 'errors' => []];

        foreach ($lines as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            $row = array_combine($header, array_pad(str_getcsv($line, $delimiter), count($header), null)) ?: [];
            $type = trim((string) ($row['event_type'] ?? ''));
            $employeeId = isset($row['employee_number']) ? ($numbers[trim($row['employee_number'])] ?? null) : null;
            $external = trim((string) ($row['external_user_ref'] ?? '')) ?: null;
            try {
                $at = CarbonImmutable::parse(trim((string) ($row['occurred_at'] ?? '')), $tz);
            } catch (\Throwable) {
                $at = null;
            }
            if (! in_array($type, AttendanceEvent::TYPES, true) || ! $at || (! $employeeId && ! $external)) {
                $result['errors'][] = ['line' => $i + 2, 'message' => __('api.errors.import_line_invalid')];

                continue;
            }
            $id = Uuid::uuid5(self::IMPORT_NAMESPACE, $this->tenant()->organizationId().'|'.($employeeId ?? $external).'|'.$type.'|'.$at->toIso8601String())->toString();
            $inserted = DB::table('attendance_events')->insertOrIgnore([
                'id' => $id, 'organization_id' => $this->tenant()->organizationId(), 'employee_id' => $employeeId, 'external_user_ref' => $external,
                'event_type' => $type, 'capture_method' => 'import', 'occurred_at' => $at->toIso8601String(), 'import_reference' => $reference,
                'entered_by' => $this->tenant()->userId(), 'payload' => json_encode($row), 'validation_status' => 'pending',
            ]);
            $inserted ? $result['imported']++ : $result['duplicates']++;
        }
        $result['processing'] = app(AttendanceEngine::class)->processPending();
        $this->audit()->log('import', 'attendance_events', null, newValues: ['reference' => $reference, 'imported' => $result['imported']]);

        return response()->json(['data' => $result + ['import_reference' => $reference]]);
    }

    /** Rapprochement manuel d'un pointage non identifié (une seule fois, RG006). */
    public function match(Request $request, string $id): JsonResponse
    {
        $this->authorize('attendance.adjust');
        $event = $this->find($id);
        if ($event->employee_id) {
            throw ApiException::make('invalid_transition', 409);
        }
        $data = $request->validate(['employee_id' => ['required', 'uuid', Rule::exists('employees', 'id')->where('organization_id', $this->tenant()->organizationId())]]);
        $event->update(['employee_id' => $data['employee_id'], 'validation_status' => 'pending']);
        app(AttendanceEngine::class)->processPending([$data['employee_id']]);
        $this->audit()->log('match', 'attendance_events', $event->id, newValues: $data);

        return response()->json(['data' => $this->present($event->fresh())]);
    }

    /** Demande de correction d'un pointage (annulation, changement d'heure ou de type). */
    public function adjust(Request $request, string $id): JsonResponse
    {
        $this->authorize('attendance.adjust');
        $event = $this->find($id);
        if (! $event->employee_id) {
            throw ApiException::make('invalid_transition', 409);
        }
        $rules = AttendanceAdjustmentController::adjustmentRules(null, $this->tenant()->organizationId());
        $rules['adjustment_type'] = ['required', Rule::in(['void_event', 'change_time', 'change_type'])];
        unset($rules['attendance_event_id'], $rules['work_date']);
        $data = $request->validate($rules);
        $data = AttendanceAdjustmentController::prepareRequest($data + ['employee_id' => $event->employee_id, 'attendance_event_id' => $event->id], $this->tenant()->userId());
        $adjustment = AttendanceAdjustment::create($data);

        return response()->json(['data' => $this->present($event->fresh()) + ['adjustment_id' => $adjustment->id]], 201);
    }

    /** Enregistre un pointage (identifiant généré ici, source applicative) puis le traite. */
    public function record(array $data): AttendanceEvent
    {
        $event = AttendanceEvent::create($data + ['id' => (string) Str::uuid7(), 'validation_status' => 'pending', 'received_at' => now()]);
        app(AttendanceEngine::class)->processPending([$event->employee_id]);

        return $event;
    }

    private function find(string $id): AttendanceEvent
    {
        if (! Str::isUuid($id)) {
            throw ApiException::make('not_found', 404);
        }

        return AttendanceEvent::query()->findOrFail($id);
    }

    public static function present(AttendanceEvent $e): array
    {
        $e->loadMissing(['employee.person', 'device', 'site']);

        return [
            'id' => $e->id, 'employee' => $e->employee?->summary(), 'employee_id' => $e->employee_id, 'external_user_ref' => $e->external_user_ref,
            'event_type' => $e->event_type, 'capture_method' => $e->capture_method, 'occurred_at' => AttendanceEngine::local($e->occurred_at),
            'received_at' => AttendanceEngine::local($e->received_at), 'attendance_device' => $e->device ? ['id' => $e->device->id, 'code' => $e->device->code, 'name_display' => $e->device->code] : null,
            'site' => $e->site ? ['id' => $e->site->id, 'code' => $e->site->code, 'name_display' => $e->site->translate('name')] : null,
            'justification' => $e->justification, 'import_reference' => $e->import_reference, 'validation_status' => $e->validation_status,
            'status' => $e->validation_status, 'label' => $e->event_type,
        ];
    }
}
