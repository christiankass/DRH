<?php

namespace App\Http\Middleware;

use App\Modules\Core\Tenancy\TenantContext;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Garantit qu'une requête démarre et se termine sans contexte d'institution résiduel dans la
 * session PostgreSQL (connexions réutilisées : Octane, tests, pool en mode session).
 */
class ResetTenantContext
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $this->tenant->reset();
        } catch (QueryException $e) {
            // Base indisponible : la requête échouera plus loin (ou /health répondra 503).
            report($e);
        }

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            $this->tenant->reset();
        } catch (QueryException) {
            // connexion perdue : rien à nettoyer
        }
    }
}
