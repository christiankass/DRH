<?php

namespace App\Modules\Missions\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Missions\Models\Mission;
use App\Modules\Missions\Models\MissionReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Rapports de mission, rédigés par un participant puis acceptés par le gestionnaire. */
class MissionReportController extends CrudController
{
    protected function model(): string
    {
        return MissionReport::class;
    }

    protected function table(): string
    {
        return 'mission_reports';
    }

    protected function viewPermission(): string
    {
        return 'missions.view';
    }

    protected function managePermission(): string
    {
        return 'missions.manage';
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
        $request->validate(['mission_id' => ['nullable', 'uuid']]);

        return MissionReport::query()->with(['author.person', 'mission'])
            ->when($request->query('mission_id'), fn ($q, $id) => $q->where('mission_id', $id))
            ->orderByDesc('submitted_at');
    }

    protected function editable(Model $model): bool
    {
        return $model->accepted_at === null;
    }

    protected function rules(?Model $model): array
    {
        return [
            'mission_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('missions')],
            'submitted_by_employee_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('employees', true)],
            'summary' => [$model ? 'sometimes' : 'required', 'string', 'max:20000'],
            'document_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('documents', true)],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        if (! $model) {
            /** @var Mission $mission */
            $mission = Mission::query()->findOrFail($data['mission_id']);
            if (! in_array($mission->status, ['in_progress', 'completed'], true)) {
                throw ApiException::make('mission_not_started', 409);
            }
            if (! $mission->participants()->where('employee_id', $data['submitted_by_employee_id'])->exists()) {
                throw ValidationException::withMessages(['submitted_by_employee_id' => __('api.errors.not_participant')]);
            }
            $data['submitted_at'] = now();
        }

        return $data;
    }

    public function accept(string $id): JsonResponse
    {
        $this->authorize('missions.manage');
        /** @var MissionReport $report */
        $report = $this->find($id);
        if ($report->accepted_at) {
            throw ApiException::make('invalid_transition', 409);
        }
        $report->update(['accepted_by' => $this->tenant()->userId(), 'accepted_at' => now()]);
        $this->audit()->log('update', 'mission_reports', $report->id, newValues: ['accepted' => true]);

        return response()->json(['data' => $this->present($report->fresh())]);
    }

    protected function present(Model $r): array
    {
        /** @var MissionReport $r */
        $r->loadMissing(['author.person', 'mission']);

        return [
            'id' => $r->id, 'mission_id' => $r->mission_id,
            'mission' => $r->mission ? ['id' => $r->mission->id, 'reference_number' => $r->mission->reference_number, 'status' => $r->mission->status] : null,
            'submitted_by_employee_id' => $r->submitted_by_employee_id, 'author' => $r->author?->summary(), 'summary' => $r->summary,
            'document_id' => $r->document_id, 'submitted_at' => $r->submitted_at?->toIso8601String(),
            'accepted_at' => $r->accepted_at?->toIso8601String(), 'status' => $r->accepted_at ? 'accepted' : 'submitted', 'editable' => $this->editable($r),
            'label' => ($r->mission?->reference_number ?? '').' · '.($r->author?->person?->fullName() ?? ''),
        ];
    }
}
