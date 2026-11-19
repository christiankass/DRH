<?php

namespace App\Http\Controllers;

use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

/**
 * Les contrôleurs sont mis en cache par la route (et réutilisés d'une requête à l'autre sous
 * Octane ou dans les tests) : les services liés à la requête (contexte d'institution, journal
 * d'audit) sont donc résolus à chaque appel, jamais injectés dans le constructeur.
 */
abstract class Controller
{
    use AuthorizesRequests;

    protected function tenant(): TenantContext
    {
        return app(TenantContext::class);
    }

    protected function audit(): AuditLogger
    {
        return app(AuditLogger::class);
    }
}
