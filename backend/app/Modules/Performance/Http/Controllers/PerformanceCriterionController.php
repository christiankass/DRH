<?php

namespace App\Modules\Performance\Http\Controllers;

use App\Modules\Core\Http\CrudController;
use App\Modules\Core\Http\I18nRules;
use App\Modules\Performance\Models\PerformanceCriterion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Critères d'évaluation de l'institution (savoir-être, qualité du travail...), avec pondération par défaut. */
class PerformanceCriterionController extends CrudController
{
    protected function model(): string
    {
        return PerformanceCriterion::class;
    }

    protected function table(): string
    {
        return 'performance_criteria';
    }

    protected function viewPermission(): string
    {
        return 'performance.view';
    }

    protected function managePermission(): string
    {
        return 'performance.manage';
    }

    protected function optionalI18nFields(): array
    {
        return ['description'];
    }

    protected function inUse(Model $model): bool
    {
        return DB::table('performance_review_scores')->where('performance_criterion_id', $model->getKey())->exists();
    }

    protected function rules(?Model $model): array
    {
        return I18nRules::for('description', required: false, max: 2000, sometimes: true) + [
            'default_weight' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function present(Model $c): array
    {
        /** @var PerformanceCriterion $c */
        return ['id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'name_display' => $c->translate('name'),
            'description' => $c->description, 'description_display' => $c->description ? $c->translate('description') : null,
            'default_weight' => $c->default_weight, 'is_active' => $c->is_active];
    }
}
