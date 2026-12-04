<?php

namespace App\Modules\Edge\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Edge\Models\EdgeNode;
use App\Modules\Edge\Services\EdgeSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Synchronisation Edge ↔ Cloud (M18, RG016). Authentification par la clé du serveur Edge
 * (en-tête « Authorization: Bearer edge_… » ou « X-Edge-Key »), jamais par un compte utilisateur.
 * Les traitements s'exécutent dans le contexte de l'institution du serveur (isolation RLS).
 */
class EdgeSyncController extends Controller
{
    /** Nombre maximal de pointages par lot. */
    public const MAX_EVENTS = 5000;

    private function service(): EdgeSyncService
    {
        return app(EdgeSyncService::class);
    }

    /** Exécute $callback pour le serveur Edge authentifié par la clé de la requête. */
    private function asNode(Request $request, \Closure $callback): JsonResponse
    {
        $key = (string) ($request->bearerToken() ?: $request->header('X-Edge-Key'));
        $found = str_starts_with($key, 'edge_') ? $this->service()->nodeForKey($key) : null;
        if (! $found) {
            throw ApiException::make('edge_unauthenticated', 401);
        }
        if (! in_array($found->status, ['active', 'provisioning'], true)) {
            throw ApiException::make('edge_disabled', 403);
        }

        return app(TenantContext::class)->runAs(null, $found->organization_id, function () use ($found, $callback) {
            return response()->json(['data' => $callback(EdgeNode::query()->findOrFail($found->id))]);
        });
    }

    /** Réception d'un lot de pointages (idempotent). */
    public function sync(Request $request): JsonResponse
    {
        return $this->asNode($request, function (EdgeNode $node) use ($request) {
            $data = $request->validate([
                'batch_id' => ['required', 'uuid'],
                'covers_until' => ['nullable', 'date'],
                'software_version' => ['nullable', 'string', 'max:40'],
                'first_sequence' => ['nullable', 'integer', 'min:0'],
                'last_sequence' => ['nullable', 'integer', 'min:0'],
                'events' => ['present', 'array', 'max:'.self::MAX_EVENTS],
            ]);
            $data['events'] = $request->input('events', []);

            return $this->service()->receive($node, $data, hash('sha256', $request->getContent()));
        });
    }

    /** Configuration descendante (terminaux, enrôlements) et signal de vie. */
    public function config(Request $request): JsonResponse
    {
        return $this->asNode($request, fn (EdgeNode $node) => $this->service()->config($node));
    }
}
