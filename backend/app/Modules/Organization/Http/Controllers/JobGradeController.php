<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Organization\Models\JobGrade;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Grades administratifs (intitulés officiels fournis par chaque institution). */
class JobGradeController extends StructureCrudController
{
    protected function model(): string
    {
        return JobGrade::class;
    }

    protected function table(): string
    {
        return 'job_grades';
    }

    protected function query(Request $request): Builder
    {
        return JobGrade::query()
            ->when($request->query('job_category_id'), fn ($q, $id) => $q->where('job_category_id', $id))
            ->when($request->boolean('active_only'), fn ($q) => $q->where('is_active', true))
            ->orderBy('rank_order')->orderBy('code');
    }

    protected function rules(?Model $model): array
    {
        return [
            'job_category_id' => ['sometimes', 'nullable', 'uuid',
                Rule::exists('job_categories', 'id')->where('organization_id', app(TenantContext::class)->organizationId())],
            'rank_order' => ['sometimes', 'integer', 'between:0,32767'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function inUse(Model $model): bool
    {
        return DB::table('positions')->where('job_grade_id', $model->getKey())->exists()
            || DB::table('employee_grades')->where('job_grade_id', $model->getKey())->exists();
    }

    protected function present(Model $grade): array
    {
        /** @var JobGrade $grade */
        return [
            'id' => $grade->id,
            'code' => $grade->code,
            'name' => $grade->name,
            'name_display' => $grade->translate('name'),
            'job_category_id' => $grade->job_category_id,
            'rank_order' => $grade->rank_order,
            'is_active' => $grade->is_active,
        ];
    }
}
