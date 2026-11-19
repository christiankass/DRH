<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Organization\Models\Department;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Organigramme : unités organisationnelles arborescentes et historisées.
 * GET /departments?tree=1 renvoie l'arbre des unités en vigueur à la date ?date= (aujourd'hui).
 * Une unité supprimée de l'organigramme est fermée (valid_to) ; la suppression définitive
 * n'est possible que pour une unité sans sous-unité, poste ni affectation.
 */
class DepartmentController extends StructureCrudController
{
    protected function model(): string
    {
        return Department::class;
    }

    protected function table(): string
    {
        return 'departments';
    }

    protected function query(Request $request): Builder
    {
        $request->validate(['date' => ['nullable', 'date'], 'include_closed' => ['nullable', 'boolean']]);

        return Department::query()
            ->with('type:id,code,name,hierarchy_level')
            ->unless($request->boolean('include_closed'), fn ($q) => $q->activeOn($request->query('date')))
            ->when($request->query('parent_id'), fn ($q, $id) => $q->where('parent_id', $id))
            ->orderBy('code');
    }

    public function index(Request $request): JsonResponse
    {
        if (! $request->boolean('tree')) {
            return parent::index($request);
        }
        $this->authorize('organizations.view');
        $units = $this->query($request)->get();
        $stats = $this->stats($units->pluck('id')->all());
        $byParent = $units->groupBy(fn ($u) => $u->parent_id ?? 'root');
        $ids = $units->pluck('id')->flip();

        $build = function (string $parent) use (&$build, $byParent, $stats): array {
            return ($byParent[$parent] ?? collect())->map(fn ($u) => [
                ...$this->present($u, $stats),
                'children' => $build($u->id),
            ])->values()->all();
        };
        // Racines : sans parent, ou dont le parent n'est pas en vigueur à la date demandée.
        $roots = $units->filter(fn ($u) => $u->parent_id === null || ! $ids->has($u->parent_id));
        $tree = $roots->map(fn ($u) => [...$this->present($u, $stats), 'children' => $build($u->id)])->values();

        return response()->json(['data' => $tree]);
    }

    protected function rules(?Model $model): array
    {
        $org = app(TenantContext::class)->organizationId();

        return [
            'parent_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('departments', 'id')->where('organization_id', $org)->whereNull('deleted_at')],
            'org_unit_type_id' => [$model ? 'sometimes' : 'required', 'uuid', Rule::exists('org_unit_types', 'id')->where('organization_id', $org)],
            'site_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('sites', 'id')->where('organization_id', $org)->whereNull('deleted_at')],
            'short_name' => ['sometimes', 'nullable', 'string', 'max:50'],
            'valid_from' => ['sometimes', 'date'],
            'valid_to' => ['sometimes', 'nullable', 'date', 'after_or_equal:valid_from'],
        ];
    }

    protected function validateBusiness(array $data, ?Model $model): void
    {
        $parentId = $data['parent_id'] ?? null;
        if ($model && $parentId) {
            // Le déclencheur SQL refuse aussi les cycles ; on renvoie ici une erreur lisible.
            $descendants = DB::select(
                'with recursive d as (select id from departments where id = ? union select c.id from departments c join d on c.parent_id = d.id) select id from d',
                [$model->getKey()]
            );
            if (in_array($parentId, array_column($descendants, 'id'), true)) {
                throw ApiException::make('org_chart_cycle', 422, ['parent_id' => [__('api.errors.org_chart_cycle')]]);
            }
        }
        $from = $data['valid_from'] ?? $model?->valid_from?->toDateString();
        if (isset($data['valid_to']) && $from && $data['valid_to'] < $from) {
            throw ApiException::make('validation_failed', 422, ['valid_to' => [__('validation.after_or_equal', ['attribute' => 'valid_to', 'date' => $from])]]);
        }
    }

    /** Fermeture d'une unité à une date (et de ses sous-unités encore ouvertes). */
    public function close(Request $request, string $id): JsonResponse
    {
        $this->authorize('organizations.manage');
        $unit = $this->find($id);
        $data = $request->validate(['valid_to' => ['required', 'date', 'after_or_equal:'.$unit->valid_from->toDateString()]]);

        DB::transaction(function () use ($unit, $data) {
            $ids = array_column(DB::select(
                'with recursive d as (select id from departments where id = ? union select c.id from departments c join d on c.parent_id = d.id where c.deleted_at is null) select id from d',
                [$unit->id]
            ), 'id');
            DB::table('departments')->whereIn('id', $ids)
                ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>', $data['valid_to']))
                ->update(['valid_to' => $data['valid_to'], 'updated_at' => now()]);
        });

        return $this->show($unit->id);
    }

    protected function inUse(Model $model): bool
    {
        return DB::table('departments')->where('parent_id', $model->getKey())->whereNull('deleted_at')->exists()
            || DB::table('positions')->where('department_id', $model->getKey())->whereNull('deleted_at')->exists()
            || DB::table('employee_assignments')->where('department_id', $model->getKey())->exists();
    }

    /** @return array<string, object> Postes budgétés / occupés et sous-unités par unité. */
    private function stats(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $positions = DB::table('positions as p')
            ->leftJoin('v_position_occupancy as o', 'o.position_id', '=', 'p.id')
            ->whereIn('p.department_id', $ids)->whereNull('p.deleted_at')
            ->groupBy('p.department_id')
            ->selectRaw('p.department_id, count(p.id) as positions, coalesce(sum(p.budgeted_headcount), 0) as budgeted, coalesce(sum(o.occupied), 0) as occupied')
            ->get()->keyBy('department_id');
        $heads = DB::table('positions')->whereIn('department_id', $ids)->where('is_unit_head', true)->whereNull('deleted_at')
            ->get(['department_id', 'id', 'title'])->keyBy('department_id');

        $out = [];
        foreach ($ids as $id) {
            $out[$id] = (object) ['positions' => $positions[$id] ?? null, 'head' => $heads[$id] ?? null];
        }

        return $out;
    }

    protected function present(Model $unit, ?array $stats = null): array
    {
        /** @var Department $unit */
        $stats ??= $this->stats([$unit->id]);
        $s = $stats[$unit->id] ?? null;
        $headTitle = $s?->head ? json_decode($s->head->title, true) : null;

        return [
            'id' => $unit->id,
            'code' => $unit->code,
            'name' => $unit->name,
            'name_display' => $unit->translate('name'),
            'short_name' => $unit->short_name,
            'parent_id' => $unit->parent_id,
            'org_unit_type_id' => $unit->org_unit_type_id,
            'org_unit_type' => $unit->type ? ['id' => $unit->type->id, 'code' => $unit->type->code, 'name_display' => $unit->type->translate('name'), 'hierarchy_level' => $unit->type->hierarchy_level] : null,
            'site_id' => $unit->site_id,
            'valid_from' => $unit->valid_from?->toDateString(),
            'valid_to' => $unit->valid_to?->toDateString(),
            'is_active' => $unit->valid_to === null || $unit->valid_to->toDateString() >= now()->toDateString(),
            'positions_count' => (int) ($s?->positions->positions ?? 0),
            'budgeted_headcount' => (int) ($s?->positions->budgeted ?? 0),
            'occupied_headcount' => (int) ($s?->positions->occupied ?? 0),
            'head_position' => $s?->head ? ['id' => $s->head->id, 'title_display' => I18nText::resolve($headTitle)] : null,
        ];
    }
}
