<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Organization\Models\Position;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Postes budgétaires : effectif prévu, titulaires en cours, postes vacants. */
class PositionController extends StructureCrudController
{
    public const STATUSES = ['planned', 'active', 'frozen', 'closed'];

    protected function model(): string
    {
        return Position::class;
    }

    protected function table(): string
    {
        return 'positions';
    }

    protected function i18nFields(): array
    {
        return ['title'];
    }

    protected function optionalI18nFields(): array
    {
        return ['description'];
    }

    protected function query(Request $request): Builder
    {
        $request->validate([
            'department_id' => ['nullable', 'uuid'],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'vacant_only' => ['nullable', 'boolean'],
        ]);

        return Position::query()
            ->with(['department:id,code,name', 'grade:id,code,name'])
            ->when($request->query('department_id'), fn ($q, $id) => $q->where('department_id', $id))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->boolean('vacant_only'), fn ($q) => $q->whereIn('id',
                DB::table('v_position_occupancy')->where('vacancies', '>', 0)->select('position_id')))
            ->orderBy('code');
    }

    protected function rules(?Model $model): array
    {
        $org = app(TenantContext::class)->organizationId();

        return [
            'department_id' => [$model ? 'sometimes' : 'required', 'uuid', Rule::exists('departments', 'id')->where('organization_id', $org)->whereNull('deleted_at')],
            'job_grade_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('job_grades', 'id')->where('organization_id', $org)],
            'description' => ['sometimes', 'nullable', 'array:fr,en'],
            'description.fr' => ['nullable', 'string', 'max:5000'],
            'description.en' => ['nullable', 'string', 'max:5000'],
            'is_unit_head' => ['sometimes', 'boolean'],
            'budgeted_headcount' => ['sometimes', 'integer', 'between:0,32767'],
            'status' => ['sometimes', Rule::in(self::STATUSES)],
        ];
    }

    protected function inUse(Model $model): bool
    {
        return DB::table('employee_assignments')->where('position_id', $model->getKey())->exists();
    }

    protected function present(Model $position): array
    {
        /** @var Position $position */
        $occupancy = DB::table('v_position_occupancy')->where('position_id', $position->id)->first();
        $description = $position->description ? array_filter($position->description) : null;

        return [
            'id' => $position->id,
            'code' => $position->code,
            'title' => $position->title,
            'title_display' => $position->translate('title'),
            'description' => $description ?: null,
            'department_id' => $position->department_id,
            'department' => $position->department ? ['id' => $position->department->id, 'code' => $position->department->code, 'name_display' => $position->department->translate('name')] : null,
            'job_grade_id' => $position->job_grade_id,
            'job_grade' => $position->grade ? ['id' => $position->grade->id, 'code' => $position->grade->code, 'name_display' => $position->grade->translate('name')] : null,
            'is_unit_head' => $position->is_unit_head,
            'budgeted_headcount' => $position->budgeted_headcount,
            'occupied' => (int) ($occupancy->occupied ?? 0),
            'vacancies' => $occupancy ? (int) $occupancy->vacancies : 0,
            'status' => $position->status,
        ];
    }
}
