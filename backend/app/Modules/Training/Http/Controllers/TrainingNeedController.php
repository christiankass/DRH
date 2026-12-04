<?php

namespace App\Modules\Training\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Training\Models\TrainingNeed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Besoins en formation, individuels ou par unité : identifiés, planifiés, traités ou écartés. */
class TrainingNeedController extends CrudController
{
    private const TRANSITIONS = ['plan' => [['identified'], 'planned'], 'address' => [['identified', 'planned'], 'addressed'],
        'dismiss' => [['identified', 'planned'], 'dismissed']];

    protected function model(): string
    {
        return TrainingNeed::class;
    }

    protected function table(): string
    {
        return 'training_needs';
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
        $request->validate(['status' => ['nullable', Rule::in(TrainingNeed::STATUSES)], 'department_id' => ['nullable', 'uuid'],
            'employee_id' => ['nullable', 'uuid'], 'competency_id' => ['nullable', 'uuid']]);

        return TrainingNeed::query()->with(['employee.person', 'department', 'competency'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('department_id'), fn ($q, $id) => $q->where('department_id', $id))
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('competency_id'), fn ($q, $id) => $q->where('competency_id', $id))
            ->orderByRaw("CASE priority WHEN 'critical' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")->orderByDesc('created_at');
    }

    protected function editable(Model $model): bool
    {
        return in_array($model->status, ['identified', 'planned'], true);
    }

    protected function rules(?Model $model): array
    {
        return [
            'employee_id' => ['sometimes', 'nullable', 'required_without:department_id', 'uuid', $this->existsInOrg('employees', true)],
            'department_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('departments', true)],
            'competency_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('competencies', 'id')
                ->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $this->tenant()->organizationId()))],
            'description' => [$model ? 'sometimes' : 'required', 'string', 'max:5000'],
            'priority' => ['sometimes', Rule::in(TrainingNeed::PRIORITIES)],
            'source' => [$model ? 'sometimes' : 'required', Rule::in(TrainingNeed::SOURCES)],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        return $model ? $data : $data + ['status' => 'identified'];
    }

    public function transition(string $id, string $action): JsonResponse
    {
        $this->authorize('training.manage');
        $need = $this->find($id);
        [$from, $to] = self::TRANSITIONS[$action];
        if (! in_array($need->status, $from, true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        $need->update(['status' => $to]);

        return response()->json(['data' => $this->present($need->fresh())]);
    }

    protected function present(Model $n): array
    {
        /** @var TrainingNeed $n */
        return ['id' => $n->id, 'employee_id' => $n->employee_id, 'employee' => $n->employee?->summary(), 'department_id' => $n->department_id,
            'department' => self::ref($n->department), 'competency_id' => $n->competency_id, 'competency' => self::ref($n->competency),
            'description' => $n->description, 'priority' => $n->priority, 'source' => $n->source, 'status' => $n->status,
            'created_at' => $n->created_at?->toIso8601String(), 'editable' => $this->editable($n),
            'label' => mb_strimwidth($n->description, 0, 80, '…')];
    }
}
