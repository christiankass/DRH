<?php

namespace App\Modules\Missions\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Missions\Models\MissionExpense;
use App\Modules\Missions\Models\MissionParticipant;
use App\Modules\Workflow\Services\WorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Dépenses de mission à justifier (pièce jointe), examinées une à une : acceptée ou rejetée.
 * Saisie possible une fois la mission validée, jusqu'à sa clôture.
 */
class MissionExpenseController extends CrudController
{
    private const OPEN = ['approved', 'in_progress', 'completed'];

    protected function model(): string
    {
        return MissionExpense::class;
    }

    protected function table(): string
    {
        return 'mission_expenses';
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
        $request->validate(['mission_id' => ['nullable', 'uuid'], 'mission_participant_id' => ['nullable', 'uuid'],
            'status' => ['nullable', Rule::in(MissionExpense::STATUSES)]]);

        return MissionExpense::query()->with(['participant.employee.person', 'participant.mission'])
            ->when($request->query('mission_participant_id'), fn ($q, $id) => $q->where('mission_participant_id', $id))
            ->when($request->query('mission_id'), fn ($q, $id) => $q->whereHas('participant', fn ($p) => $p->where('mission_id', $id)))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('expense_date');
    }

    protected function editable(Model $model): bool
    {
        return $model->status === 'submitted' && in_array($model->participant?->mission?->status, self::OPEN, true);
    }

    protected function rules(?Model $model): array
    {
        $req = $model ? 'sometimes' : 'required';

        return [
            'mission_participant_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('mission_participants')],
            'expense_category' => [$req, Rule::in(MissionExpense::CATEGORIES)],
            'expense_date' => ['sometimes', 'nullable', 'date'],
            'amount' => [$req, 'numeric', 'gt:0', 'max:999999999'],
            'currency' => [$req, 'string', 'size:3', Rule::exists('currencies', 'code')],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'receipt_document_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('documents', true)],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        if (! $model) {
            $participant = MissionParticipant::query()->with('mission')->findOrFail($data['mission_participant_id']);
            if (! in_array($participant->mission?->status, self::OPEN, true)) {
                throw ApiException::make('mission_not_approved', 409);
            }
            $data['status'] = 'submitted';
        }

        return $data;
    }

    /** Examen d'une dépense ; le participant ne valide pas ses propres dépenses. */
    public function review(string $id, string $decision): JsonResponse
    {
        $this->authorize('missions.manage');
        /** @var MissionExpense $expense */
        $expense = $this->find($id);
        if (! $this->editable($expense)) {
            throw ApiException::make('invalid_transition', 409);
        }
        if ($expense->participant->employee_id === app(WorkflowService::class)->ownEmployeeId()) {
            throw ApiException::make('same_requester', 403);
        }
        $status = $decision === 'accept' ? 'accepted' : 'rejected';
        $expense->update(['status' => $status, 'reviewed_by' => $this->tenant()->userId()]);
        $this->audit()->log('update', 'mission_expenses', $expense->id, newValues: ['status' => $status]);

        return response()->json(['data' => $this->present($expense->fresh())]);
    }

    protected function present(Model $e): array
    {
        /** @var MissionExpense $e */
        $e->loadMissing(['participant.employee.person', 'participant.mission']);
        $p = $e->participant;

        return [
            'id' => $e->id, 'mission_participant_id' => $e->mission_participant_id, 'employee' => $p?->employee?->summary(),
            'mission' => $p?->mission ? ['id' => $p->mission->id, 'reference_number' => $p->mission->reference_number] : null,
            'expense_category' => $e->expense_category, 'expense_date' => $e->expense_date?->toDateString(), 'amount' => $e->amount,
            'currency' => $e->currency, 'description' => $e->description, 'receipt_document_id' => $e->receipt_document_id,
            'status' => $e->status, 'editable' => $this->editable($e),
            'label' => ($p?->mission?->reference_number ?? '').' · '.$e->amount.' '.$e->currency,
        ];
    }
}
