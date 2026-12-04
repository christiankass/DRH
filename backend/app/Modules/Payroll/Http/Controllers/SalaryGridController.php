<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Payroll\Models\SalaryGrid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Grilles salariales versionnées (D-PAIE-1). Une grille se prépare en brouillon (barèmes par
 * grade et échelon), puis elle est validée : elle ne change plus et sert au calcul.
 */
class SalaryGridController extends CrudController
{
    protected function model(): string
    {
        return SalaryGrid::class;
    }

    protected function table(): string
    {
        return 'salary_grids';
    }

    protected function viewPermission(): string
    {
        return 'payroll.view';
    }

    protected function managePermission(): string
    {
        return 'payroll.configure';
    }

    protected function query(Request $request): Builder
    {
        return SalaryGrid::query()->withCount('scales')->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('valid_from')->orderBy('code');
    }

    protected function editable(Model $model): bool
    {
        return $model->status === 'draft';
    }

    protected function rules(?Model $model): array
    {
        $p = $model ? 'sometimes' : 'required';

        return [
            'currency' => [$p, 'string', 'size:3', Rule::exists('currencies', 'code')],
            'legal_reference' => ['sometimes', 'nullable', 'string', 'max:255'],
            'valid_from' => [$p, 'date'],
            'valid_to' => ['sometimes', 'nullable', 'date', 'after_or_equal:valid_from'],
        ];
    }

    /** Validation : la grille devient applicable ; la précédente grille de même code est close la veille. */
    public function approve(string $id): JsonResponse
    {
        $this->authorize('payroll.configure');
        /** @var SalaryGrid $grid */
        $grid = $this->find($id);
        if ($grid->status !== 'draft') {
            throw ApiException::make('invalid_transition', 409);
        }
        if (! $grid->scales()->exists()) {
            throw ApiException::make('validation_failed', 422, ['scales' => [__('api.errors.grid_empty')]]);
        }
        SalaryGrid::query()->where('code', $grid->code)->where('status', 'active')->whereNull('valid_to')
            ->where('valid_from', '<', $grid->valid_from)->update(['valid_to' => $grid->valid_from->copy()->subDay()->toDateString()]);
        $grid->update(['status' => 'active', 'approved_by' => $this->tenant()->userId(), 'approved_at' => now()]);
        $this->audit()->log('approve', 'salary_grids', $grid->id);

        return response()->json(['data' => $this->present($grid->fresh())]);
    }

    public function retire(Request $request, string $id): JsonResponse
    {
        $this->authorize('payroll.configure');
        $grid = $this->find($id);
        $data = $request->validate(['valid_to' => ['nullable', 'date', 'after_or_equal:'.$grid->valid_from->toDateString()]]);
        if ($grid->status !== 'active') {
            throw ApiException::make('invalid_transition', 409);
        }
        $grid->update(['status' => 'retired', 'valid_to' => $data['valid_to'] ?? now()->toDateString()]);
        $this->audit()->log('retire', 'salary_grids', $grid->id);

        return response()->json(['data' => $this->present($grid->fresh())]);
    }

    protected function present(Model $g): array
    {
        /** @var SalaryGrid $g */
        return ['id' => $g->id, 'code' => $g->code, 'name' => $g->name, 'name_display' => $g->translate('name'), 'currency' => $g->currency,
            'legal_reference' => $g->legal_reference, 'valid_from' => $g->valid_from?->toDateString(), 'valid_to' => $g->valid_to?->toDateString(),
            'status' => $g->status, 'approved_at' => $g->approved_at?->toIso8601String(),
            'scales_count' => $g->scales_count ?? $g->scales()->count(), 'editable' => $g->status === 'draft'];
    }
}
