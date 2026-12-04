<?php

namespace App\Modules\Performance\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Performance\Models\PerformanceCycle;
use App\Modules\Performance\Models\PerformanceObjective;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Objectifs individuels ou d'unité : convenus, suivis puis évalués (taux d'atteinte). */
class PerformanceObjectiveController extends CrudController
{
    protected function model(): string
    {
        return PerformanceObjective::class;
    }

    protected function table(): string
    {
        return 'performance_objectives';
    }

    protected function viewPermission(): string
    {
        return 'performance.view';
    }

    protected function managePermission(): string
    {
        return 'performance.manage';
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
        $request->validate(['performance_cycle_id' => ['nullable', 'uuid'], 'employee_id' => ['nullable', 'uuid'], 'department_id' => ['nullable', 'uuid'],
            'status' => ['nullable', Rule::in(PerformanceObjective::STATUSES)]]);

        return PerformanceObjective::query()->with(['cycle', 'employee.person', 'department'])
            ->when($request->query('performance_cycle_id'), fn ($q, $id) => $q->where('performance_cycle_id', $id))
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('department_id'), fn ($q, $id) => $q->where('department_id', $id))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderBy('created_at');
    }

    protected function editable(Model $model): bool
    {
        return $model->status === 'draft' && $model->cycle?->status !== 'closed';
    }

    protected function rules(?Model $model): array
    {
        return [
            'performance_cycle_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('performance_cycles')],
            'employee_id' => [$model ? 'prohibited' : 'nullable', 'required_without:department_id', 'uuid', $this->existsInOrg('employees', true)],
            'department_id' => [$model ? 'prohibited' : 'nullable', 'uuid', 'prohibits:employee_id', $this->existsInOrg('departments', true)],
            'title' => [$model ? 'sometimes' : 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'indicator' => ['sometimes', 'nullable', 'string', 'max:255'],
            'target_value' => ['sometimes', 'nullable', 'string', 'max:100'],
            'weight' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999'],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        if (! $model && PerformanceCycle::query()->whereKey($data['performance_cycle_id'])->value('status') === 'closed') {
            throw ApiException::make('cycle_closed', 409);
        }

        return $model ? $data : $data + ['status' => 'draft'];
    }

    public function agree(string $id): JsonResponse
    {
        $this->authorize('performance.manage');
        $objective = $this->find($id);
        if ($objective->status !== 'draft') {
            throw ApiException::make('invalid_transition', 409);
        }
        $objective->update(['status' => 'agreed']);

        return response()->json(['data' => $this->present($objective->fresh())]);
    }

    /** Évaluation de l'objectif : valeur atteinte, taux et appréciation. */
    public function assess(Request $request, string $id): JsonResponse
    {
        $this->authorize('performance.manage');
        $objective = $this->find($id);
        $data = $request->validate([
            'achieved_value' => ['nullable', 'string', 'max:100'],
            'achievement_rate' => ['required', 'numeric', 'min:0', 'max:999'],
            'status' => ['required', Rule::in(['achieved', 'partially_achieved', 'not_achieved'])],
        ]);
        if (! in_array($objective->status, ['agreed', 'in_progress', 'achieved', 'partially_achieved', 'not_achieved'], true) || $objective->cycle->status === 'closed') {
            throw ApiException::make('invalid_transition', 409);
        }
        $objective->update($data);

        return response()->json(['data' => $this->present($objective->fresh())]);
    }

    public function cancel(string $id): JsonResponse
    {
        $this->authorize('performance.manage');
        $objective = $this->find($id);
        if (in_array($objective->status, ['cancelled'], true) || $objective->cycle->status === 'closed') {
            throw ApiException::make('invalid_transition', 409);
        }
        $objective->update(['status' => 'cancelled']);

        return response()->json(['data' => $this->present($objective->fresh())]);
    }

    protected function present(Model $o): array
    {
        /** @var PerformanceObjective $o */
        return ['id' => $o->id, 'performance_cycle_id' => $o->performance_cycle_id, 'cycle' => self::ref($o->cycle),
            'employee_id' => $o->employee_id, 'employee' => $o->employee?->summary(), 'department_id' => $o->department_id, 'department' => self::ref($o->department),
            'title' => $o->title, 'description' => $o->description, 'indicator' => $o->indicator, 'target_value' => $o->target_value,
            'achieved_value' => $o->achieved_value, 'weight' => $o->weight, 'achievement_rate' => $o->achievement_rate, 'status' => $o->status,
            'editable' => $this->editable($o)];
    }
}
