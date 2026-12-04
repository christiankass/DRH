<?php

namespace App\Modules\Training\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Training\Models\EmployeeTraining;
use App\Modules\Training\Models\TrainingSession;
use App\Modules\Training\Services\TrainingService;
use App\Modules\Workflow\Services\WorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Historique de formation : inscriptions aux sessions (dans la limite des places) et formations
 * externes déclarées ; résultat (présence, réussite, note, avis du participant).
 */
class EmployeeTrainingController extends CrudController
{
    private const RESULTS = ['attended', 'completed', 'failed', 'absent'];

    protected function model(): string
    {
        return EmployeeTraining::class;
    }

    protected function table(): string
    {
        return 'employee_trainings';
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
        $request->validate(['employee_id' => ['nullable', 'uuid'], 'training_session_id' => ['nullable', 'uuid'],
            'status' => ['nullable', Rule::in(EmployeeTraining::STATUSES)]]);

        return EmployeeTraining::query()->with(['employee.person', 'session.program'])
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('training_session_id'), fn ($q, $id) => $q->where('training_session_id', $id))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc(DB::raw('coalesce(start_date, created_at::date)'));
    }

    protected function editable(Model $model): bool
    {
        return in_array($model->status, ['nominated', 'registered'], true);
    }

    protected function rules(?Model $model): array
    {
        return [
            'employee_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('employees', true)],
            'training_session_id' => [$model ? 'prohibited' : 'nullable', 'uuid', $this->existsInOrg('training_sessions'),
                Rule::unique('employee_trainings', 'training_session_id')->where('employee_id', request('employee_id'))],
            'external_title' => [$model ? 'sometimes' : 'nullable', 'required_without:training_session_id', 'nullable', 'string', 'max:255'],
            'external_provider' => ['sometimes', 'nullable', 'string', 'max:200'],
            'start_date' => ['sometimes', 'nullable', 'date'],
            'end_date' => ['sometimes', 'nullable', 'date', 'after_or_equal:start_date'],
            'status' => ['sometimes', Rule::in(['nominated', 'registered'])],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        if ($model) {
            return $data;
        }
        if (! empty($data['training_session_id'])) {
            // Verrou : deux inscriptions simultanées ne dépassent pas la capacité.
            $session = TrainingSession::query()->whereKey($data['training_session_id'])->lockForUpdate()->first();
            if (! in_array($session->status, ['planned', 'open'], true)) {
                throw ApiException::make('session_not_open', 409);
            }
            $taken = EmployeeTraining::query()->where('training_session_id', $session->id)->whereNotIn('status', ['cancelled'])->count();
            if ($session->capacity && $taken >= $session->capacity) {
                throw ApiException::make('session_full', 409);
            }
            $data['start_date'] ??= $session->start_date->toDateString();
            $data['end_date'] ??= $session->end_date->toDateString();
            $data['external_title'] = null;
            $data['external_provider'] = null;

            return $data + ['status' => 'registered'];
        }

        // Formation externe déclarée : enregistrée directement comme suivie.
        return $data + ['status' => 'completed'];
    }

    public function store(Request $request): JsonResponse
    {
        return DB::transaction(fn () => parent::store($request));
    }

    /** Résultat : présence, réussite ou échec, note, avis du participant. */
    public function result(Request $request, string $id, TrainingService $service): JsonResponse
    {
        $this->authorize('training.manage');
        /** @var EmployeeTraining $training */
        $training = $this->find($id);
        $data = $request->validate([
            'status' => ['required', Rule::in(self::RESULTS)],
            'score' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'evaluation_rating' => ['nullable', 'integer', 'between:1,5'],
            'evaluation_comment' => ['nullable', 'string', 'max:5000'],
        ]);
        if (! in_array($training->status, ['nominated', 'registered', 'attended'], true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        if ($training->session && ! in_array($training->session->status, ['in_progress', 'completed'], true)) {
            throw ApiException::make('session_not_started', 409);
        }
        DB::transaction(function () use ($training, $data, $service) {
            $training->update($data);
            if ($data['status'] === 'completed') {
                $service->completed($training->fresh());
            }
        });
        $this->audit()->log('update', 'employee_trainings', $training->id, newValues: ['status' => $data['status']]);

        return response()->json(['data' => $this->present($training->fresh())]);
    }

    public function cancel(string $id): JsonResponse
    {
        $this->authorize('training.manage');
        $training = $this->find($id);
        if (! in_array($training->status, ['nominated', 'registered'], true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        $training->update(['status' => 'cancelled']);

        return response()->json(['data' => $this->present($training->fresh())]);
    }

    /** Portail agent : mes formations. */
    public function mine(): JsonResponse
    {
        $employeeId = app(WorkflowService::class)->ownEmployeeId();
        if (! $employeeId) {
            throw ApiException::make('no_employee_record', 403);
        }
        $rows = EmployeeTraining::query()->with('session.program')->where('employee_id', $employeeId)
            ->orderByDesc(DB::raw('coalesce(start_date, created_at::date)'))->get();

        return response()->json(['data' => $rows->map(fn ($t) => $this->present($t))->values()]);
    }

    protected function present(Model $t): array
    {
        /** @var EmployeeTraining $t */
        $s = $t->session;

        return ['id' => $t->id, 'employee_id' => $t->employee_id, 'employee' => $t->employee?->summary(),
            'training_session_id' => $t->training_session_id,
            'session' => $s ? ['id' => $s->id, 'code' => $s->code, 'status' => $s->status] : null,
            'title' => $s ? $s->program?->translate('title') : $t->external_title,
            'provider' => $s ? $s->provider_name : $t->external_provider, 'is_external' => $s === null,
            'external_title' => $t->external_title, 'external_provider' => $t->external_provider,
            'start_date' => $t->start_date?->toDateString(), 'end_date' => $t->end_date?->toDateString(), 'status' => $t->status,
            'score' => $t->score, 'evaluation_rating' => $t->evaluation_rating, 'evaluation_comment' => $t->evaluation_comment,
            'editable' => $this->editable($t)];
    }
}
