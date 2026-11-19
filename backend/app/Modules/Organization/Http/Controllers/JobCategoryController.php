<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Modules\Organization\Models\JobCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Catégories professionnelles (paramétrées selon le statut applicable ; aucune valeur imposée). */
class JobCategoryController extends StructureCrudController
{
    protected function model(): string
    {
        return JobCategory::class;
    }

    protected function table(): string
    {
        return 'job_categories';
    }

    protected function query(Request $request): Builder
    {
        return JobCategory::query()->orderBy('sort_order')->orderBy('code');
    }

    protected function rules(?Model $model): array
    {
        return ['sort_order' => ['sometimes', 'integer', 'between:0,32767']];
    }

    protected function inUse(Model $model): bool
    {
        return DB::table('job_grades')->where('job_category_id', $model->getKey())->exists();
    }

    protected function present(Model $category): array
    {
        /** @var JobCategory $category */
        return [
            'id' => $category->id,
            'code' => $category->code,
            'name' => $category->name,
            'name_display' => $category->translate('name'),
            'sort_order' => $category->sort_order,
            'grades_count' => DB::table('job_grades')->where('job_category_id', $category->id)->count(),
        ];
    }
}
