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

        // Connexion et second facteur : par compte (ou étape de vérification) et par adresse IP.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(implode('|', [
            mb_strtolower((string) $request->input('email')),
            $request->user()?->id ?? substr(hash('sha256', (string) $request->input('challenge_token')), 0, 16),
            $request->ip(),
        ])));
        // Gestion de sa propre vérification en deux étapes (codes et mot de passe redemandés).
        RateLimiter::for('mfa', fn (Request $request) => Limit::perMinute(10)->by('mfa|'.($request->user()?->id ?: $request->ip())));
        // Mot de passe oublié / réinitialisation : limite l'envoi d'e-mails et les essais de jetons.
        RateLimiter::for('password', fn (Request $request) => [
            Limit::perMinute(5)->by('pwd|'.mb_strtolower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perHour(30)->by('pwd-ip|'.$request->ip()),
        ]);
        // Serveurs Edge : un lot toutes les quelques secondes au plus, par adresse IP.
        RateLimiter::for('edge', fn (Request $request) => Limit::perMinute(60)->by('edge|'.$request->ip()));
        // Une page de l'interface appelle plusieurs ressources (session, liste, listes de référence).
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(config('sigrh.api_rate_per_minute'))
            ->by($request->user()?->id ?: $request->ip()));
    }
}
