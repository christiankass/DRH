<?php

namespace App\Modules\Training\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Training\Models\EmployeeTraining;
use App\Modules\Training\Models\TrainingSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Sessions de formation : planifiée, inscriptions ouvertes, en cours, terminée ou annulée. */
class TrainingSessionController extends CrudController
{
    private const TRANSITIONS = ['open' => [['planned'], 'open'], 'start' => [['planned', 'open'], 'in_progress'],
        'complete' => [['in_progress'], 'completed'], 'cancel' => [['planned', 'open', 'in_progress'], 'cancelled']];

    protected function model(): string
    {
        return TrainingSession::class;
    }

    protected function table(): string
    {
        return 'training_sessions';
    }

    protected function viewPermission(): string
    {
        return 'training.view';
    }

    protected function managePermission(): string
    {
        return 'training.manage';
    }

    protected function i18nFields(): array
    {
        return [];
    }

    protected function query(Request $request): Builder
    {
        $request->validate(['status' => ['nullable', Rule::in(TrainingSession::STATUSES)], 'training_program_id' => ['nullable', 'uuid'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        return TrainingSession::query()->with(['program', 'site'])
            ->withCount(['participants' => fn ($q) => $q->whereNotIn('status', ['cancelled'])])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('training_program_id'), fn ($q, $id) => $q->where('training_program_id', $id))
            ->when($request->query('from'), fn ($q, $d) => $q->where('end_date', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->where('start_date', '<=', $d))
            ->orderByDesc('start_date');
    }

    protected function editable(Model $model): bool
    {
        return in_array($model->status, ['planned', 'open'], true);
    }

    protected function inUse(Model $model): bool
    {
        return $model->participants()->exists();
    }

    protected function rules(?Model $model): array
    {
        $p = $model ? 'sometimes' : 'required';

        return [
            'training_program_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('training_programs')],
            'start_date' => [$p, 'date'],
            'end_date' => [$p, 'date', 'after_or_equal:start_date'],
            'location' => ['sometimes', 'nullable', 'string', 'max:200'],
            'site_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('sites')],
            'delivery_mode' => ['sometimes', Rule::in(TrainingSession::MODES)],
            'provider_name' => ['sometimes', 'nullable', 'string', 'max:200'],
            'trainer_names' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'trainer_employee_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('employees', true)],
            'capacity' => ['sometimes', 'nullable', 'integer', 'between:1,9999'],
            'language' => ['sometimes', 'nullable', Rule::in(config('sigrh.locales'))],
            'cost_amount' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'cost_currency' => ['sometimes', 'nullable', 'required_with:cost_amount', 'string', 'size:3', Rule::exists('currencies', 'code')],
            'funding_source' => ['sometimes', 'nullable', 'string', 'max:150'],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        if ($model && isset($data['capacity'])) {
            $taken = EmployeeTraining::query()->where('training_session_id', $model->id)->whereNotIn('status', ['cancelled'])->count();
            if ($data['capacity'] < $taken) {
                throw ApiException::make('session_full', 409);
            }
        }

        return $model ? $data : $data + ['status' => 'planned'];
    }

    public function transition(string $id, string $action): JsonResponse
    {
        $this->authorize('training.manage');
        $session = $this->find($id);
        [$from, $to] = self::TRANSITIONS[$action];
        if (! in_array($session->status, $from, true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        DB::transaction(function () use ($session, $to) {
            $session->update(['status' => $to]);
            if ($to === 'cancelled') {
                EmployeeTraining::query()->where('training_session_id', $session->id)->whereIn('status', ['nominated', 'registered'])->update(['status' => 'cancelled']);
            }
        });
        $this->audit()->log('update', 'training_sessions', $session->id, newValues: ['status' => $to]);

        return response()->json(['data' => $this->present($session->fresh())]);
    }

    protected function present(Model $s): array
    {
        /** @var TrainingSession $s */
        $count = $s->participants_count ?? $s->participants()->whereNotIn('status', ['cancelled'])->count();

        return ['id' => $s->id, 'code' => $s->code, 'training_program_id' => $s->training_program_id,
            'program' => $s->program ? ['id' => $s->program->id, 'code' => $s->program->code, 'title_display' => $s->program->translate('title'),
                'is_certifying' => $s->program->is_certifying] : null,
            'start_date' => $s->start_date?->toDateString(), 'end_date' => $s->end_date?->toDateString(), 'location' => $s->location,
            'site_id' => $s->site_id, 'site' => self::ref($s->site), 'delivery_mode' => $s->delivery_mode, 'provider_name' => $s->provider_name,
            'trainer_names' => $s->trainer_names, 'trainer_employee_id' => $s->trainer_employee_id, 'capacity' => $s->capacity,
            'participants_count' => $count, 'seats_left' => $s->capacity ? max(0, $s->capacity - $count) : null,
            'language' => $s->language, 'cost_amount' => $s->cost_amount, 'cost_currency' => $s->cost_currency, 'currency' => $s->cost_currency,
            'funding_source' => $s->funding_source, 'status' => $s->status, 'editable' => $this->editable($s),
            'name_display' => $s->code.' · '.($s->program?->translate('title') ?? '')];
    }
}
