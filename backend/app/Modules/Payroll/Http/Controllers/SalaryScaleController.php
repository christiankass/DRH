<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Payroll\Models\SalaryGrid;
use App\Modules\Payroll\Models\SalaryScale;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Barèmes d'une grille : montant de base par grade et échelon (modifiables tant que la grille est en brouillon). */
class SalaryScaleController extends CrudController
{
    protected function model(): string
    {
        return SalaryScale::class;
    }

    protected function table(): string
    {
        return 'salary_scales';
    }

    protected function viewPermission(): string
    {
        return 'payroll.view';
    }

    protected function managePermission(): string
    {
        return 'payroll.configure';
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
        $request->validate(['salary_grid_id' => ['nullable', 'uuid'], 'job_grade_id' => ['nullable', 'uuid']]);

        return SalaryScale::query()->with(['grid', 'grade'])
            ->when($request->query('salary_grid_id'), fn ($q, $id) => $q->where('salary_grid_id', $id))
            ->when($request->query('job_grade_id'), fn ($q, $id) => $q->where('job_grade_id', $id))
            ->join('job_grades as jg', 'jg.id', '=', 'salary_scales.job_grade_id')
            ->orderBy('jg.rank_order')->orderBy('jg.code')->orderBy('salary_scales.step')->select('salary_scales.*');
    }

    protected function editable(Model $model): bool
    {
        return $model->grid?->status === 'draft';
    }

    protected function rules(?Model $model): array
    {
        $p = $model ? 'sometimes' : 'required';
        $grid = request('salary_grid_id', $model?->salary_grid_id);

        return [
            'salary_grid_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('salary_grids')],
            'job_grade_id' => [$p, 'uuid', $this->existsInOrg('job_grades'),
                Rule::unique('salary_scales')->where('salary_grid_id', $grid)->where('step', (int) request('step', $model?->step ?? 1))->ignore($model?->getKey())],
            'step' => ['sometimes', 'integer', 'between:1,99'],
            'base_amount' => [$p, 'numeric', 'min:0', 'max:9999999999999'],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        $grid = SalaryGrid::query()->find($data['salary_grid_id'] ?? $model?->salary_grid_id);
        if ($grid?->status !== 'draft') {
            throw ApiException::make('locked', 409);
        }

        return $data;
    }

    protected function present(Model $s): array
    {
        /** @var SalaryScale $s */
        return ['id' => $s->id, 'salary_grid_id' => $s->salary_grid_id, 'salary_grid' => self::ref($s->grid), 'job_grade_id' => $s->job_grade_id,
            'job_grade' => self::ref($s->grade), 'step' => $s->step, 'base_amount' => $s->base_amount, 'currency' => $s->grid?->currency,
            'editable' => $s->grid?->status === 'draft', 'label' => ($s->grade?->code ?? '').' / '.$s->step];
    }
}
