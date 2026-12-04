<?php

namespace App\Modules\Edge\Services;

use App\Modules\Attendance\Services\AttendanceEngine;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Edge\Models\EdgeNode;
use App\Modules\Edge\Models\SyncBatch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Réception des lots de pointages d'un serveur Edge (RG016). Idempotent à deux niveaux :
 * un lot déjà reçu (même identifiant) renvoie le même accusé de réception, et un pointage déjà
 * enregistré (même identifiant, généré par l'Edge) est compté comme doublon. Les pointages sont
 * ensuite rapprochés des agents (enrôlements) et les journées recalculées. L'Edge n'est jamais
 * source de vérité pour la paie : il ne fait que transmettre des événements bruts.
 */
class EdgeSyncService
{
    /** Tolérance d'horloge pour un pointage « dans le futur » (minutes). */
    private const CLOCK_SKEW_MINUTES = 5;

    private const CAPTURE_METHODS = ['fingerprint', 'face', 'rfid', 'nfc', 'pin'];

    private const EVENT_TYPES = ['check_in', 'check_out', 'break_start', 'break_end', 'authorized_exit', 'return', 'other'];

    public function __construct(private readonly TenantContext $tenant) {}

    /** Serveur Edge correspondant à une clé (null si inconnue). */
    public function nodeForKey(string $key): ?object
    {
        return DB::selectOne('select * from app_find_edge_node(?)', [hash('sha256', $key)]);
    }

    /** Accusé de réception d'un lot (déjà reçu ou nouveau). */
    public function receive(EdgeNode $node, array $data, string $checksum): array
    {
        $existing = SyncBatch::query()->find($data['batch_id']);
        if ($existing) {
            return $this->ack($existing, true);
        }
        $devices = DB::table('attendance_devices')->where('edge_node_id', $node->id)->pluck('id', 'code');
        $numbers = DB::table('employees')->whereNull('deleted_at')->pluck('id', 'employee_number');
        $limit = now()->addMinutes(self::CLOCK_SKEW_MINUTES);
        $rows = [];
        $errors = [];
        foreach ($data['events'] ?? [] as $i => $e) {
            $error = $this->check($e, $devices, $limit);
            if ($error) {
                $errors[] = ['index' => $i, 'id' => $e['id'] ?? null, 'reason' => $error];

                continue;
            }
            $rows[] = [
                'id' => $e['id'], 'organization_id' => $node->organization_id, 'site_id' => $node->site_id, 'edge_node_id' => $node->id,
                'attendance_device_id' => isset($e['device_code']) ? $devices[$e['device_code']] : null, 'sync_batch_id' => $data['batch_id'],
                'employee_id' => isset($e['employee_number']) ? ($numbers[$e['employee_number']] ?? null) : null,
                'external_user_ref' => $e['external_user_ref'] ?? null, 'event_type' => $e['event_type'], 'capture_method' => $e['capture_method'],
                'occurred_at' => CarbonImmutable::parse($e['occurred_at'])->utc()->toIso8601String(), 'received_at' => now(),
                'device_sequence_number' => $e['sequence'] ?? null, 'payload' => json_encode(['raw' => $e]), 'validation_status' => 'pending',
            ];
        }

        return DB::transaction(function () use ($node, $data, $rows, $errors, $checksum) {
            // Le lot d'abord : les pointages y font référence (clé étrangère).
            $batch = SyncBatch::create([
                'id' => $data['batch_id'], 'edge_node_id' => $node->id, 'direction' => 'upload', 'payload_type' => 'attendance_events',
                'first_sequence' => $data['first_sequence'] ?? null, 'last_sequence' => $data['last_sequence'] ?? null,
                'covers_until' => $data['covers_until'] ?? null, 'item_count' => count($data['events'] ?? []),
                'status' => 'processing', 'payload_checksum' => $checksum, 'received_at' => now(),
            ]);
            $accepted = 0;
            foreach (array_chunk($rows, 500) as $chunk) {
                $accepted += DB::table('attendance_events')->insertOrIgnore($chunk);
            }
            $duplicates = count($rows) - $accepted;
            $batch->update([
                'accepted_count' => $accepted, 'duplicate_count' => $duplicates, 'rejected_count' => count($errors),
                'status' => $errors ? 'partially_rejected' : 'acknowledged', 'error_details' => $errors ?: null, 'acknowledged_at' => now(),
            ]);
            $synced = isset($data['covers_until']) ? CarbonImmutable::parse($data['covers_until']) : null;
            $node->update(array_filter([
                'status' => $node->status === 'provisioning' ? 'active' : null, 'last_seen_at' => now(),
                'software_version' => $data['software_version'] ?? null,
                'last_synced_until' => $synced && (! $node->last_synced_until || $synced->gt($node->last_synced_until)) ? $synced : null,
            ], fn ($v) => $v !== null));
            $this->process($rows);
            DB::table('audit_logs')->insert([
                'organization_id' => $node->organization_id, 'action' => 'sync', 'entity_type' => 'sync_batches', 'entity_id' => $batch->id,
                'new_values' => json_encode(['edge_node' => $node->code, 'accepted' => $accepted, 'duplicates' => $duplicates, 'rejected' => count($errors)]),
                'source' => 'edge', 'request_id' => request()->attributes->get('request_id'), 'ip_address' => request()->ip(),
            ]);

            return $this->ack($batch->fresh(), false);
        });
    }

    /** Motif de rejet d'un pointage, ou null s'il est recevable. */
    private function check(mixed $e, $devices, $limit): ?string
    {
        if (! is_array($e) || ! isset($e['id']) || ! is_string($e['id']) || ! Str::isUuid($e['id'])) {
            return 'invalid_id';
        }
        if (! in_array($e['event_type'] ?? null, self::EVENT_TYPES, true)) {
            return 'invalid_event_type';
        }
        if (! in_array($e['capture_method'] ?? null, self::CAPTURE_METHODS, true)) {
            return 'invalid_capture_method';
        }
        if (empty($e['external_user_ref']) && empty($e['employee_number'])) {
            return 'missing_identity';
        }
        if (isset($e['device_code']) && ! isset($devices[$e['device_code']])) {
            return 'unknown_device';
        }
        try {
            $at = CarbonImmutable::parse((string) ($e['occurred_at'] ?? ''));
        } catch (\Throwable) {
            return 'invalid_time';
        }
        if (empty($e['occurred_at']) || $at->gt($limit)) {
            return 'invalid_time';
        }

        return null;
    }

    /** Rapprochement des agents puis recalcul des journées concernées (jusqu'à hier inclus, aujourd'hui en cours). */
    private function process(array $rows): void
    {
        if (! $rows) {
            return;
        }
        $engine = app(AttendanceEngine::class);
        $engine->processPending();
        $ids = DB::table('attendance_events')->whereIn('id', array_column($rows, 'id'))->where('validation_status', 'valid')
            ->distinct()->pluck('employee_id')->filter()->values()->all();
        $dates = array_map(fn ($r) => substr($r['occurred_at'], 0, 10), $rows);
        $to = min(max($dates), now()->toDateString());
        if ($ids && min($dates) <= $to) {
            $engine->consolidate($ids, min($dates), $to);
        }
    }

    public function ack(SyncBatch $b, bool $replay): array
    {
        return [
            'batch_id' => $b->id, 'status' => $b->status, 'replay' => $replay, 'item_count' => $b->item_count,
            'accepted' => $b->accepted_count, 'duplicates' => $b->duplicate_count, 'rejected' => $b->rejected_count,
            'errors' => $b->error_details ?? [], 'acknowledged_at' => $b->acknowledged_at?->toIso8601String(),
        ];
    }

    /** Configuration descendante : terminaux du serveur et enrôlements actifs (aucune donnée biométrique). */
    public function config(EdgeNode $node): array
    {
        $devices = DB::table('attendance_devices')->where('edge_node_id', $node->id)->whereIn('status', ['active', 'maintenance'])
            ->get(['id', 'code', 'vendor', 'model', 'serial_number', 'capture_method', 'protocol', 'timezone', 'status']);
        $enrollments = DB::table('employee_device_enrollments as x')->join('employees as e', 'e.id', '=', 'x.employee_id')
            ->leftJoin('attendance_devices as d', 'd.id', '=', 'x.attendance_device_id')
            ->whereNull('x.revoked_at')->whereIn('e.lifecycle_status', ['active', 'suspended'])
            ->where(fn ($q) => $q->whereNull('x.attendance_device_id')->orWhere('d.edge_node_id', $node->id))
            ->get(['x.external_user_ref', 'd.code as device_code', 'e.employee_number']);
        $node->update(['last_seen_at' => now()]);

        return ['node' => ['code' => $node->code, 'status' => $node->status], 'server_time' => now()->toIso8601String(),
            'devices' => $devices, 'enrollments' => $enrollments, 'last_synced_until' => $node->last_synced_until?->toIso8601String()];
    }
}
