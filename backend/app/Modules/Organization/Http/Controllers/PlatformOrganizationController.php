<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\I18nRules;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Organization\Http\Resources\OrganizationResource;
use App\Modules\Organization\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Administration nationale des institutions hébergées (multi-organisations) : création,
 * modification, suspension. Réservée aux comptes is_platform_admin ; chaque écriture est tracée.
 */
class PlatformOrganizationController extends Controller
{
    public const TYPES = ['ministry', 'directorate', 'institute', 'emergency_center', 'provincial_division', 'hospital', 'program', 'project', 'other'];

    public function __construct(private readonly TenantContext $tenant, private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $this->guard($request);
        $items = $this->tenant->asPlatformAdmin(fn () => Organization::query()->orderBy('code')->get());

        return response()->json(['data' => OrganizationResource::collection($items)]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->guard($request);
        $data = $this->validated($request, null);
        $organization = $this->tenant->asPlatformAdmin(fn () => Organization::create($data));
        $this->audit->log('organization_created', 'organizations', $organization->id, sensitive: true, organizationId: $organization->id, newValues: ['code' => $organization->code]);

        return response()->json(['data' => new OrganizationResource($organization)], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $this->guard($request);
        if (! Str::isUuid($id)) {
            throw ApiException::make('not_found', 404);
        }
        $organization = $this->tenant->asPlatformAdmin(function () use ($request, $id) {
            $organization = Organization::findOrFail($id);
            $organization->fill($this->validated($request, $organization))->save();

            return $organization;
        });
        $this->audit->log('organization_updated', 'organizations', $organization->id, sensitive: true, organizationId: $organization->id, newValues: $request->all());

        return response()->json(['data' => new OrganizationResource($organization)]);
    }

    private function guard(Request $request): void
    {
        if (! $request->user()->is_platform_admin) {
            throw ApiException::make('platform_admin_required', 403);
        }
    }

    private function validated(Request $request, ?Organization $organization): array
    {
        $creating = $organization === null;
        $req = $creating ? 'required' : 'sometimes';
        $data = $this->tenant->asPlatformAdmin(fn () => $request->validate([
            'code' => [$req, 'string', 'max:30', 'regex:/^[A-Za-z0-9_.-]+$/', Rule::unique('organizations', 'code')->ignore($organization?->id)],
            'acronym' => [$req, 'string', 'max:30'],
            ...I18nRules::for('name', sometimes: ! $creating),
            'organization_type' => [$req, Rule::in(self::TYPES)],
            'parent_organization_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('organizations', 'id'), Rule::notIn(array_filter([$organization?->id]))],
            'head_office_province_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('provinces', 'id')],
            'default_locale' => ['sometimes', Rule::in(config('sigrh.locales'))],
            'default_currency' => [$req, 'string', 'size:3', Rule::exists('currencies', 'code')],
            'timezone' => ['sometimes', 'timezone:all'],
            'status' => ['sometimes', Rule::in(['onboarding', 'active', 'suspended', 'archived'])],
        ]));
        if (array_key_exists('name', $data)) {
            $data['name'] = I18nRules::clean($data['name']);
        }

        return $data;
    }
}
