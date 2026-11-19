<?php

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\ResetTenantContext;
use App\Http\Middleware\ResolveOrganization;
use App\Http\Middleware\SetLocale;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Exceptions\ApiExceptionRenderer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [
            AssignRequestId::class,
            ResetTenantContext::class,
            SetLocale::class,
        ]);
        $middleware->alias(['organization' => ResolveOrganization::class]);
        // L'institution doit être résolue après l'authentification et avant les autorisations.
        $middleware->prependToPriorityList(
            SubstituteBindings::class,
            ResolveOrganization::class,
        );
        // API sans session : une requête non authentifiée reçoit 401, pas une redirection.
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
        $exceptions->render(new ApiExceptionRenderer);
        // Erreurs métier attendues (4xx) : réponse normalisée, pas de trace dans le journal.
        $exceptions->dontReport(ApiException::class);
    })->create();
