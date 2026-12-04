<?php

namespace App\Modules\Training\Http\Controllers;

use App\Modules\Core\Http\CrudController;
use App\Modules\Training\Models\EmployeeCompetency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Évaluations de compétences des agents, en ajout seul (l'historique est conservé). La
 * cartographie retient la dernière évaluation de chaque compétence.
 */
class EmployeeCompetencyController extends CrudController
{
    protected function model(): string
    {
        return EmployeeCompetency::class;
    }

    protected function table(): string
    {
        return 'employee_competencies';
    }

    protected function viewPermission(): string
    {
        return 'training.view';
    }

    protected function managePermission(): string
    {
        return 'training.manage';
    }

    protected function hasCode(): bool
    {
        return false;
    }

    protected function i18nFields(): array
    {
        return [];
    }

    protected function query(Request $request): Builder
    {
        $request->validate(['employee_id' => ['nullable', 'uuid'], 'competency_id' => ['nullable', 'uuid']]);

        return EmployeeCompetency::query()->with(['employee.person', 'competency'])
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('competency_id'), fn ($q, $id) => $q->where('competency_id', $id))
            ->orderByDesc('assessed_at');
    }

    protected function editable(Model $model): bool
    {
        return false;
    }

    protected function rules(?Model $model): array
    {
        return [
            'employee_id' => ['required', 'uuid', $this->existsInOrg('employees', true)],
            'competency_id' => ['required', 'uuid', Rule::exists('competencies', 'id')
                ->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $this->tenant()->organizationId()))],
            'level' => ['required', 'integer', 'between:1,5'],
            'source' => ['required', Rule::in(['self', 'supervisor', 'certification', 'evaluation'])],
            'assessed_at' => ['sometimes', 'nullable', 'date', 'before_or_equal:today'],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        if (empty($data['assessed_at'])) {
            unset($data['assessed_at']);
        }

        return $data + ['assessed_by' => $this->tenant()->userId()];
    }

    /**
     * Cartographie : dernier niveau de chaque agent pour chaque compétence, avec, pour une unité,
     * la couverture par compétence (agents évalués, niveau moyen).
     */
    public function matrix(Request $request): JsonResponse
    {
        $this->authorize('training.view');
        $request->validate(['department_id' => ['nullable', 'uuid'], 'competency_id' => ['nullable', 'uuid'], 'min_level' => ['nullable', 'integer', 'between:1,5']]);
        $latest = DB::table('employee_competencies as ec')
            ->select('ec.employee_id', 'ec.competency_id', 'ec.level', 'ec.assessed_at')
            ->selectRaw('row_number() over (partition by ec.employee_id, ec.competency_id order by ec.assessed_at desc, ec.id desc) as rn');
        $rows = DB::query()->fromSub($latest, 'l')->where('l.rn', 1)
            ->join('employees as e', 'e.id', '=', 'l.employee_id')->whereNull('e.deleted_at')->where('e.lifecycle_status', '!=', 'exited')
            ->join('people as p', 'p.id', '=', 'e.person_id')->join('competencies as c', 'c.id', '=', 'l.competency_id')
            ->when($request->query('department_id'), fn ($q, $d) => $q->whereExists(fn ($s) => $s->from('employee_assignments as a')
                ->whereColumn('a.employee_id', 'e.id')->where('a.department_id', $d)->where('a.status', 'active')))
            ->when($request->query('competency_id'), fn ($q, $c) => $q->where('l.competency_id', $c))
            ->when($request->query('min_level'), fn ($q, $m) => $q->where('l.level', '>=', $m))
            ->orderBy('p.last_name')->orderBy('c.code')
            ->get(['e.id as employee_id', 'e.employee_number', 'p.last_name', 'p.middle_name', 'p.first_name', 'c.id as competency_id', 'c.code', 'c.name', 'l.level', 'l.assessed_at']);
        $locale = app()->getLocale();
        $competencies = $rows->groupBy('competency_id')->map(function ($g) use ($locale) {
            $name = json_decode($g->first()->name, true);

            return ['id' => $g->first()->competency_id, 'code' => $g->first()->code, 'name_display' => $name[$locale] ?? $name['fr'] ?? reset($name),
                'employees' => $g->count(), 'average_level' => round($g->avg('level'), 1)];
        })->sortBy('code')->values();
        $employees = $rows->groupBy('employee_id')->map(fn ($g) => [
            'id' => $g->first()->employee_id, 'employee_number' => $g->first()->employee_number,
            'full_name' => trim(mb_strtoupper((string) $g->first()->last_name).' '.$g->first()->middle_name.' '.$g->first()->first_name),
            'levels' => $g->mapWithKeys(fn ($r) => [$r->competency_id => $r->level])->all(),
        ])->values();

        return response()->json(['data' => ['competencies' => $competencies, 'employees' => $employees]]);
    }

    protected function present(Model $c): array
    {
        /** @var EmployeeCompetency $c */
        return ['id' => $c->id, 'employee_id' => $c->employee_id, 'employee' => $c->employee?->summary(), 'competency_id' => $c->competency_id,
            'competency' => self::ref($c->competency), 'level' => $c->level, 'source' => $c->source,
            'assessed_at' => $c->assessed_at?->toDateString(), 'editable' => false];
    }
}
