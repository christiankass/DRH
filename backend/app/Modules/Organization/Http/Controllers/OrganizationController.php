<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Identity\Http\Resources\MembershipResource;
use App\Modules\Organization\Http\Resources\OrganizationResource;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Models\Province;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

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

    /** Fiche de l'institution active et chiffres clés de sa structure. */
    public function current(Request $request): JsonResponse
    {
        $this->authorize('organizations.view');
        $organization = Organization::findOrFail($request->attributes->get('organization')->organization_id);
        $today = now()->toDateString();

        $counts = DB::selectOne(<<<'SQL'
            select
              (select count(*) from sites where deleted_at is null and is_active) as sites,
              (select count(*) from org_unit_types) as unit_types,
              (select count(*) from departments where deleted_at is null and valid_from <= ?::date and (valid_to is null or valid_to >= ?::date)) as departments,
              (select count(*) from job_categories) as job_categories,
              (select count(*) from job_grades where is_active) as job_grades,
              (select count(*) from positions where deleted_at is null and status = 'active') as positions,
              (select coalesce(sum(budgeted_headcount), 0) from v_position_occupancy) as budgeted_headcount,
              (select coalesce(sum(occupied), 0) from v_position_occupancy) as occupied_headcount,
              (select coalesce(sum(vacancies), 0) from v_position_occupancy) as vacancies
            SQL, [$today, $today]);

        return response()->json(['data' => [
            ...(new OrganizationResource($organization))->toArray($request),
            'stats' => array_map('intval', (array) $counts),
        ]]);
    }

    /** Provinces (référentiel national). */
    public function provinces(): JsonResponse
    {
        $collator = new \Collator(app()->getLocale());
        $provinces = Province::query()->where('is_active', true)->get()
            ->map(fn (Province $p) => ['id' => $p->id, 'code' => $p->code, 'name' => $p->name, 'name_display' => I18nText::resolve($p->name)])
            ->all();
        usort($provinces, fn (array $a, array $b) => $collator->compare($a['name_display'], $b['name_display']));

        return response()->json(['data' => $provinces]);
    }

    /** Devises actives (référentiel national) : listes de choix de la paie et des frais. */
    public function currencies(): JsonResponse
    {
        $rows = DB::table('currencies')->where('is_active', true)->orderBy('code')->get(['code', 'name', 'symbol', 'decimal_places']);

        return response()->json(['data' => $rows->map(fn ($c) => ['code' => $c->code, 'name_display' => $c->code.' · '.I18nText::resolve(json_decode($c->name, true)),
            'symbol' => $c->symbol, 'decimal_places' => (int) $c->decimal_places])->values()]);
    }
}
