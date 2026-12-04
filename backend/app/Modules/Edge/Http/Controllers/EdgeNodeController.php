<?php

namespace App\Modules\Edge\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Edge\Models\EdgeNode;
use App\Modules\Edge\Models\SyncBatch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Serveurs Edge (M18) : déclaration par site, clé de synchronisation (affichée une seule fois,
 * seule son empreinte est conservée), état de synchronisation (retard, pointages à traiter) et
 * derniers lots reçus. Un serveur créé est « en préparation » jusqu'à sa première synchronisation.
 */
class EdgeNodeController extends CrudController
{
    protected function model(): string
    {
        return EdgeNode::class;
    }

    protected function table(): string
    {
        return 'edge_nodes';
    }

    protected function viewPermission(): string
    {
        return 'edge.manage';
    }

    protected function managePermission(): string
    {
        return 'edge.manage';
    }

    protected function i18nFields(): array
    {
        return [];
    }

    protected function query(Request $request): Builder
    {
        $request->validate(['status' => ['nullable', Rule::in(EdgeNode::STATUSES)], 'site_id' => ['nullable', 'uuid']]);

        return EdgeNode::query()->with('site')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('site_id'), fn ($q, $s) => $q->where('site_id', $s))
            ->orderBy('code');
    }

    protected function inUse(Model $model): bool
    {
        return $model->batches()->exists() || DB::table('attendance_devices')->where('edge_node_id', $model->id)->exists();
    }

    protected function rules(?Model $model): array
    {
        return [
            'site_id' => [$model ? 'sometimes' : 'required', 'uuid', $this->existsInOrg('sites', true)],
            'name' => [$model ? 'sometimes' : 'required', 'string', 'max:150'],
            'status' => ['sometimes', 'nullable', Rule::in(['active', 'disabled', 'retired'])],
            'expected_sync' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        if (! $model || (array_key_exists('status', $data) && $data['status'] === null)) {
            unset($data['status']);
        }
        if (isset($data['status']) && $data['status'] === 'active' && $model?->status === 'provisioning') {
            unset($data['status']); // Activé par sa première synchronisation.
        }

        // À la création : toujours « en préparation », avec une empreinte aléatoire (aucune clé valide tant qu'elle n'est pas émise).
        return $model ? $data : ['status' => 'provisioning', 'auth_key_fingerprint' => hash('sha256', Str::random(64))] + $data;
    }

    /** Nouvelle clé de synchronisation : affichée une seule fois, l'ancienne cesse de fonctionner. */
    public function issueKey(string $id): JsonResponse
    {
        $this->authorize('edge.manage');
        /** @var EdgeNode $node */
        $node = $this->find($id);
        if ($node->status === 'retired') {
            throw ApiException::make('invalid_transition', 409);
        }
        $key = 'edge_'.Str::random(48);
        $node->update(['auth_key_fingerprint' => hash('sha256', $key)]);
        $this->audit()->log('security', 'edge_nodes', $node->id, sensitive: true, newValues: ['event' => 'edge_key_issued']);

        return response()->json(['data' => ['key' => $key, 'node' => $this->present($node->fresh())]]);
    }

    protected function present(Model $n): array
    {
        /** @var EdgeNode $n */
        $n->loadMissing('site');
        $status = DB::table('v_edge_sync_status')->where('edge_node_id', $n->id)->first(['events_to_process']);
        $lagHours = $n->last_synced_until ? round($n->last_synced_until->diffInMinutes(now()) / 60, 1) : null;

        return [
            'id' => $n->id, 'code' => $n->code, 'name' => $n->name, 'site_id' => $n->site_id, 'site' => self::ref($n->site),
            'status' => $n->status, 'software_version' => $n->software_version, 'expected_sync' => $n->expected_sync,
            'last_seen_at' => $n->last_seen_at?->toIso8601String(), 'last_synced_until' => $n->last_synced_until?->toIso8601String(),
            'sync_lag_hours' => $lagHours, 'events_to_process' => (int) ($status->events_to_process ?? 0),
            'devices' => DB::table('attendance_devices')->where('edge_node_id', $n->id)->count(),
            'recent_batches' => SyncBatch::query()->where('edge_node_id', $n->id)->orderByDesc('received_at')->limit(10)->get()
                ->map(fn (SyncBatch $b) => SyncBatchController::summarize($b))->values(),
            'label' => $n->name,
        ];
    }
}
