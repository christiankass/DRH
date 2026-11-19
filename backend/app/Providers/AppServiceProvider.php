<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Identity\Models\PersonalAccessToken;
use App\Modules\Identity\Permissions;
use App\Modules\Identity\Services\PermissionResolver;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Policies\OrganizationPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Un contexte et un cache de permissions par requête ou par job.
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(PermissionResolver::class);
    }

    public function boot(): void
    {
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
        Gate::policy(Organization::class, OrganizationPolicy::class);

        // Un jeton n'est valable que pour un compte actif.
        Sanctum::authenticateAccessTokensUsing(
            fn ($token, bool $isValid) => $isValid && $token->tokenable instanceof User && $token->tokenable->isActive()
        );

        // Connexion rétablie : on y repousse le contexte d'institution courant.
        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event) {
            if ($this->app->resolved(TenantContext::class)) {
                $this->app->make(TenantContext::class)->apply($event->connection);
            }
        });

        // Toute capacité qui est un code de permission du catalogue est tranchée ici.
        Gate::before(function (User $user, string $ability) {
            if (array_key_exists($ability, Permissions::catalog())) {
                return $this->app->make(PermissionResolver::class)->has($user, $ability);
            }

            return null;
        });

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
            ->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()));
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)
            ->by($request->user()?->id ?: $request->ip()));
    }
}
