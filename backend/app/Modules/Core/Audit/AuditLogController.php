<?php

namespace App\Modules\Core\Audit;

use App\Http\Controllers\Controller;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Journal d'audit (M18, RG008/RG015) : consultation en lecture seule, filtrable. Le journal est en
 * ajout seul (trigger) et chaque consultation est elle-même tracée.
 */
class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('audit.view');
        $data = $request->validate([
            'action' => ['nullable', Rule::in(AuditLogger::ACTIONS)],
            'entity_type' => ['nullable', 'string', 'max:60'],
            'entity_id' => ['nullable', 'string', 'max:100'],
            'user_id' => ['nullable', 'uuid'],
            'source' => ['nullable', Rule::in(['app', 'db', 'edge', 'api'])],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'sensitive_only' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
        $orgId = app(TenantContext::class)->organizationId();
        $page = DB::table('audit_logs as a')->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->where('a.organization_id', $orgId)
            ->when($data['action'] ?? null, fn ($q, $v) => $q->where('a.action', $v))
            ->when($data['entity_type'] ?? null, fn ($q, $v) => $q->where('a.entity_type', $v))
            ->when($data['entity_id'] ?? null, fn ($q, $v) => $q->where('a.entity_id', $v))
            ->when($data['user_id'] ?? null, fn ($q, $v) => $q->where('a.user_id', $v))
            ->when($data['source'] ?? null, fn ($q, $v) => $q->where('a.source', $v))
            ->when($data['from'] ?? null, fn ($q, $v) => $q->where('a.occurred_at', '>=', $v))
            ->when($data['to'] ?? null, fn ($q, $v) => $q->where('a.occurred_at', '<', now()->parse($v)->addDay()->toDateString()))
            ->when($request->boolean('sensitive_only'), fn ($q) => $q->where('a.is_sensitive', true))
            ->orderByDesc('a.occurred_at')->orderByDesc('a.id')
            ->select(['a.id', 'a.action', 'a.entity_type', 'a.entity_id', 'a.old_values', 'a.new_values', 'a.is_sensitive', 'a.justification',
                'a.ip_address', 'a.request_id', 'a.source', 'a.occurred_at', 'a.user_id', 'u.email as user_email'])
            ->paginate((int) ($data['per_page'] ?? 50));
        app(AuditLogger::class)->log('view', 'audit_logs', null, sensitive: true, newValues: array_filter($data, fn ($v) => $v !== null) ?: null);

        return response()->json([
            'data' => $page->getCollection()->map(fn ($r) => [
                'id' => $r->id, 'action' => $r->action, 'entity_type' => $r->entity_type, 'entity_id' => $r->entity_id,
                'old_values' => $r->old_values ? json_decode($r->old_values, true) : null, 'new_values' => $r->new_values ? json_decode($r->new_values, true) : null,
                'is_sensitive' => (bool) $r->is_sensitive, 'justification' => $r->justification, 'ip_address' => $r->ip_address,
                'request_id' => $r->request_id, 'source' => $r->source, 'occurred_at' => now()->parse($r->occurred_at)->toIso8601String(),
                'user' => $r->user_id ? ['id' => $r->user_id, 'email' => $r->user_email] : null,
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }
}
