<?php

namespace App\Modules\Recruitment\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Recruitment\Models\RecruitmentNeed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Besoins en personnel (étapes 1 et 2) : identifiés par une unité, validés par une autre personne. */
class RecruitmentNeedController extends CrudController
{
    protected function model(): string
    {
        return RecruitmentNeed::class;
    }

    protected function table(): string
    {
        return 'recruitment_needs';
    }

    protected function viewPermission(): string
    {
        return 'recruitment.view';
    }

    protected function managePermission(): string
    {
        return 'recruitment.manage';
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
        $request->validate(['status' => ['nullable', Rule::in(RecruitmentNeed::STATUSES)], 'recruitment_plan_id' => ['nullable', 'uuid'], 'department_id' => ['nullable', 'uuid']]);

        return RecruitmentNeed::query()->with(['plan', 'department', 'position'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('recruitment_plan_id'), fn ($q, $id) => $q->where('recruitment_plan_id', $id))
            ->when($request->query('department_id'), fn ($q, $id) => $q->where('department_id', $id))
            ->orderByRaw("CASE priority WHEN 'critical' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")->orderByDesc('created_at');
    }

    protected function editable(Model $model): bool
    {
        return $model->status === 'identified';
    }

    protected function rules(?Model $model): array
    {
        $p = $model ? 'sometimes' : 'required';

        return [
            'recruitment_plan_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('recruitment_plans')],
            'department_id' => [$p, 'uuid', $this->existsInOrg('departments')],
            'position_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('positions')],
            'province_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('provinces', 'id')],
            'headcount' => [$p, 'integer', 'between:1,999'],
            'justification' => [$p, 'string', 'min:10', 'max:5000'],
            'priority' => ['sometimes', Rule::in(RecruitmentNeed::PRIORITIES)],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        return $model ? $data : $data + ['status' => 'identified', 'requested_by' => $this->tenant()->userId()];
    }

    public function validateNeed(string $id): JsonResponse
    {
        return $this->decide($id, 'validated');
    }

    public function reject(Request $request, string $id): JsonResponse
    {
        $request->validate(['comment' => ['required', 'string', 'max:2000']]);

        return $this->decide($id, 'rejected');
    }

    public function cancel(string $id): JsonResponse
    {
        $this->authorize('recruitment.manage');
        $need = $this->find($id);
        if (! in_array($need->status, ['identified', 'validated', 'in_recruitment'], true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        $need->update(['status' => 'cancelled']);

        return response()->json(['data' => $this->present($need->fresh())]);
    }

    private function decide(string $id, string $status): JsonResponse
    {
        $this->authorize('recruitment.manage');
        $need = $this->find($id);
        if ($need->status !== 'identified') {
            throw ApiException::make('invalid_transition', 409);
        }
        if ($need->requested_by === $this->tenant()->userId()) {
            throw ApiException::make('same_requester', 403);
        }
        $need->update(['status' => $status, 'validated_by' => $this->tenant()->userId(), 'validated_at' => now()]);
        $this->audit()->log($status === 'validated' ? 'approve' : 'reject', 'recruitment_needs', $need->id, newValues: ['comment' => request('comment')]);

        return response()->json(['data' => $this->present($need->fresh())]);
    }

    protected function present(Model $n): array
    {
        /** @var RecruitmentNeed $n */
        return ['id' => $n->id, 'recruitment_plan_id' => $n->recruitment_plan_id, 'recruitment_plan' => self::ref($n->plan),
            'department_id' => $n->department_id, 'department' => self::ref($n->department), 'position_id' => $n->position_id,
            'position' => self::ref($n->position, 'title'), 'province_id' => $n->province_id, 'headcount' => $n->headcount,
            'justification' => $n->justification, 'priority' => $n->priority, 'status' => $n->status,
            'validated_at' => $n->validated_at?->toIso8601String(), 'editable' => $n->status === 'identified',
            'can_validate' => $n->status === 'identified' && $n->requested_by !== $this->tenant()->userId(),
            'label' => trim(($n->department?->translate('name') ?? '').' · '.($n->position?->translate('title') ?? '').' ('.$n->headcount.')')];
    }
}
