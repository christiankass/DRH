<?php

namespace App\Modules\Edge\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Edge\Models\SyncBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Lots de synchronisation reçus des serveurs Edge (lecture seule, traçabilité RG016). */
class SyncBatchController extends Controller
{
    public static function summarize(SyncBatch $b): array
    {
        return [
            'id' => $b->id, 'edge_node_id' => $b->edge_node_id, 'direction' => $b->direction, 'payload_type' => $b->payload_type,
            'item_count' => $b->item_count, 'accepted_count' => $b->accepted_count, 'duplicate_count' => $b->duplicate_count,
            'rejected_count' => $b->rejected_count, 'status' => $b->status, 'covers_until' => $b->covers_until?->toIso8601String(),
            'received_at' => $b->received_at?->toIso8601String(), 'acknowledged_at' => $b->acknowledged_at?->toIso8601String(),
        ];
    }

    private function present(SyncBatch $b): array
    {
        $b->loadMissing('node');

        return self::summarize($b) + [
            'node' => $b->node ? ['id' => $b->node->id, 'code' => $b->node->code, 'name_display' => $b->node->name] : null,
            'error_details' => $b->error_details, 'payload_checksum' => $b->payload_checksum,
            'first_sequence' => $b->first_sequence, 'last_sequence' => $b->last_sequence,
            'label' => ($b->node?->code ?? '').' · '.$b->received_at?->toDateTimeString(),
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize('edge.manage');
        $request->validate(['edge_node_id' => ['nullable', 'uuid'], 'status' => ['nullable', Rule::in(SyncBatch::STATUSES)]]);
        $page = SyncBatch::query()->with('node')
            ->when($request->query('edge_node_id'), fn ($q, $id) => $q->where('edge_node_id', $id))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('received_at')->paginate(min(max((int) $request->query('per_page', 50), 1), 200));

        return response()->json(['data' => $page->getCollection()->map(fn ($b) => $this->present($b))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]]);
    }

    public function show(string $id): JsonResponse
    {
        $this->authorize('edge.manage');
        $batch = Str::isUuid($id) ? SyncBatch::query()->find($id) : null;
        if (! $batch) {
            throw ApiException::make('not_found', 404);
        }

        return response()->json(['data' => $this->present($batch)]);
    }
}
