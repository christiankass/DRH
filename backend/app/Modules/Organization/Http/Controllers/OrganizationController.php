<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Http\Resources\MembershipResource;
use App\Modules\Organization\Http\Resources\OrganizationResource;
use App\Modules\Organization\Http\Resources\SiteResource;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Models\Site;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OrganizationController extends Controller
{
    /** Institutions accessibles au compte (rattachements actifs). */
    public function index(Request $request): AnonymousResourceCollection
    {
        return MembershipResource::collection($request->attributes->get('memberships'));
    }

    public function show(string $id): OrganizationResource
    {
        $organization = Organization::findOrFail($id);
        $this->authorize('view', $organization);

        return new OrganizationResource($organization);
    }

    /** Sites de l'institution active. */
    public function sites(Request $request): AnonymousResourceCollection
    {
        $this->authorize('organizations.view');

        $perPage = min(max((int) $request->query('per_page', 25), 1), 100);

        return SiteResource::collection(Site::query()->orderBy('code')->paginate($perPage));
    }
}
