<?php

namespace App\Http\Middleware;

use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Organization\Models\Organization;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Choisit l'institution active et la pousse dans la session PostgreSQL (RLS).
 *
 * - X-Organization-Id parmi les rattachements actifs du compte : accepté.
 * - Administrateur national hors de ses rattachements : accepté avec X-Access-Justification,
 *   accès tracé (audit_logs.action = cross_org_access, RG014).
 * - Sinon : 403 organization_forbidden.
 * - Sans en-tête : institution par défaut du compte, sinon la première.
 *
 * Paramètre « optional » : la route accepte un compte sans institution (ex. /auth/me d'un
 * administrateur national sans rattachement).
 */
class ResolveOrganization
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(Request $request, Closure $next, string $mode = 'required'): Response
    {
        $user = $request->user();
        if ($user === null) {
            throw ApiException::make('unauthenticated', 401);
        }
        $this->tenant->setUser($user->id);

        $memberships = collect(DB::select('select * from app_current_user_memberships()'))
            ->map(function ($m) {
                $m->name = json_decode($m->name, true);

                return $m;
            });
        $request->attributes->set('memberships', $memberships);

        $requested = $request->headers->get(config('sigrh.tenancy.header'));
        $active = null;

        if ($requested !== null && $requested !== '') {
            if (! Str::isUuid($requested)) {
                throw ApiException::make('organization_forbidden', 403);
            }
            $active = $memberships->firstWhere('organization_id', $requested);
            if ($active === null) {
                $active = $this->crossOrganizationAccess($request, $user, $requested);
            }
        } else {
            $active = $memberships->first();
        }

        if ($active === null && $mode !== 'optional') {
            throw ApiException::make('organization_required', 403);
        }

        $this->tenant->setOrganization($active?->organization_id);
        $request->attributes->set('organization', $active);

        if (! $request->attributes->get('locale_explicit')) {
            app()->setLocale($user->locale ?? $active?->default_locale ?? config('sigrh.default_locale'));
        }

        return $next($request);
    }

    private function crossOrganizationAccess(Request $request, $user, string $organizationId): object
    {
        if (! $user->is_platform_admin) {
            throw ApiException::make('organization_forbidden', 403);
        }

        $justification = trim((string) $request->headers->get(config('sigrh.tenancy.justification_header'), ''));
        if (mb_strlen($justification) < 10) {
            throw ApiException::make('justification_required', 403);
        }

        $organization = $this->tenant->asPlatformAdmin(fn () => Organization::find($organizationId));
        if ($organization === null) {
            throw ApiException::make('organization_forbidden', 403);
        }

        $this->audit->log(
            action: 'cross_org_access',
            entityType: 'organizations',
            entityId: $organization->id,
            sensitive: true,
            justification: mb_substr($justification, 0, 1000),
            organizationId: $organization->id,
            userId: $user->id,
        );

        return (object) [
            'organization_id' => $organization->id,
            'code' => $organization->code,
            'acronym' => $organization->acronym,
            'name' => $organization->name,
            'organization_type' => $organization->organization_type,
            'default_locale' => $organization->default_locale,
            'is_default' => false,
            'employee_id' => null,
            'cross_access' => true,
        ];
    }
}
