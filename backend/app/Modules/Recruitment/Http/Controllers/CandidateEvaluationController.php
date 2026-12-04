<?php

namespace App\Modules\Recruitment\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\CandidateEvaluation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Présélection, tests écrits ou pratiques et entretiens d'une candidature (étape 5). */
class CandidateEvaluationController extends CrudController
{
    /** Étape atteinte par la candidature quand une évaluation de ce type est notée. */
    private const ADVANCES = ['screening' => 'shortlisted', 'written_test' => 'tested', 'practical_test' => 'tested', 'interview' => 'interviewed'];

    private const ORDER = ['received', 'shortlisted', 'tested', 'interviewed'];

    protected function model(): string
    {
        return CandidateEvaluation::class;
    }

    protected function table(): string
    {
        return 'candidate_evaluations';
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
        $request->validate(['application_id' => ['nullable', 'uuid'], 'recruitment_offer_id' => ['nullable', 'uuid']]);

        return CandidateEvaluation::query()->with('application.candidate.person', 'application.offer')
            ->when($request->query('application_id'), fn ($q, $id) => $q->where('application_id', $id))
            ->when($request->query('recruitment_offer_id'), fn ($q, $id) => $q->whereHas('application', fn ($a) => $a->where('recruitment_offer_id', $id)))
            ->orderByDesc('scheduled_at');
    }

    protected function editable(Model $model): bool
    {
        return in_array($model->application->status, ['received', 'shortlisted', 'tested', 'interviewed', 'ranked'], true);
    }

    protected function rules(?Model $model): array
    {
        $p = $model ? 'sometimes' : 'required';

        return [
            'application_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('applications')],
            'evaluation_type' => [$p, Rule::in(CandidateEvaluation::TYPES)],
            'scheduled_at' => ['sometimes', 'nullable', 'date'],
            'max_score' => ['sometimes', 'nullable', 'numeric', 'gt:0', 'max:9999', 'required_with:score'],
            'score' => ['sometimes', 'nullable', 'numeric', 'min:0', 'lte:max_score'],
            'comment' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        $application = $model?->application ?? Application::query()->find($data['application_id']);
        if (! in_array($application->status, ['received', 'shortlisted', 'tested', 'interviewed', 'ranked'], true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        if (array_key_exists('score', $data) && $data['score'] !== null) {
            $data += ['evaluator_user_id' => $this->tenant()->userId(), 'evaluated_at' => now()];
        }

        return $data;
    }

    protected function saved(Model $model, array $data, bool $created): void
    {
        /** @var CandidateEvaluation $model */
        if ($model->score === null) {
            return;
        }
        $application = $model->application;
        $target = self::ADVANCES[$model->evaluation_type];
        $current = array_search($application->status, self::ORDER, true);
        if ($current !== false && $current < array_search($target, self::ORDER, true)) {
            $application->update(['status' => $target]);
        }
    }

    protected function present(Model $e): array
    {
        /** @var CandidateEvaluation $e */
        $p = $e->application?->candidate?->person;

        return ['id' => $e->id, 'application_id' => $e->application_id, 'evaluation_type' => $e->evaluation_type,
            'candidate' => trim(implode(' ', array_filter([$p?->last_name, $p?->first_name]))),
            'offer' => $e->application?->offer?->reference_number,
            'scheduled_at' => $e->scheduled_at?->toIso8601String(), 'score' => $e->score !== null ? (float) $e->score : null,
            'max_score' => $e->max_score !== null ? (float) $e->max_score : null, 'comment' => $e->comment,
            'evaluated_at' => $e->evaluated_at?->toIso8601String(), 'editable' => $this->editable($e)];
    }
}
