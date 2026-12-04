<?php

namespace App\Modules\Performance\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Performance\Models\PerformanceCycle;
use App\Modules\Performance\Models\PerformanceReview;
use App\Modules\Performance\Services\ReviewService;
use App\Modules\Workflow\Services\WorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Évaluations : auto-évaluation, évaluation par le supérieur, calibrage. L'agent prend
 * connaissance de son évaluation et peut la contester avec un commentaire ; personne ne s'évalue
 * soi-même comme supérieur. La version finale ne change plus.
 */
class PerformanceReviewController extends CrudController
{
    protected function model(): string
    {
        return PerformanceReview::class;
    }

    protected function table(): string
    {
        return 'performance_reviews';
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
        $request->validate(['performance_cycle_id' => ['nullable', 'uuid'], 'employee_id' => ['nullable', 'uuid'],
            'review_type' => ['nullable', Rule::in(PerformanceReview::TYPES)], 'status' => ['nullable', Rule::in(PerformanceReview::STATUSES)]]);

        return PerformanceReview::query()->with(['cycle', 'employee.person', 'reviewer.person'])
            ->when($request->query('performance_cycle_id'), fn ($q, $id) => $q->where('performance_cycle_id', $id))
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('review_type'), fn ($q, $t) => $q->where('review_type', $t))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('created_at');
    }

    protected function editable(Model $model): bool
    {
        return $model->status === 'draft' && $model->review_type !== 'self';
    }

    protected function rules(?Model $model): array
    {
        return [
            'performance_cycle_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('performance_cycles')],
            'employee_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('employees', true),
                Rule::unique('performance_reviews', 'employee_id')->where('performance_cycle_id', request('performance_cycle_id'))->where('review_type', request('review_type'))],
            'review_type' => [$model ? 'prohibited' : 'required', Rule::in(['supervisor', 'calibration'])],
            'reviewer_employee_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('employees', true)],
            'strengths' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'improvement_areas' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'comments' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        if ($model) {
            return $data;
        }
        $cycle = PerformanceCycle::query()->find($data['performance_cycle_id']);
        $open = $data['review_type'] === 'calibration' ? ['review'] : ['in_progress', 'review'];
        if (! in_array($cycle->status, $open, true)) {
            throw ApiException::make('cycle_not_open', 409);
        }
        $data['reviewer_employee_id'] ??= app(WorkflowService::class)->ownEmployeeId();
        // Séparation des rôles : on n'évalue pas son propre travail comme supérieur.
        if ($data['reviewer_employee_id'] === $data['employee_id'] || app(WorkflowService::class)->ownEmployeeId() === $data['employee_id']) {
            throw ApiException::make('same_requester', 403);
        }

        return $data + ['status' => 'draft'];
    }

    public function show(string $id): JsonResponse
    {
        $this->authorize('performance.view');

        return response()->json(['data' => $this->present($this->find($id), detailed: true)]);
    }

    public function scores(Request $request, string $id, ReviewService $service): JsonResponse
    {
        $this->authorize('performance.manage');
        /** @var PerformanceReview $review */
        $review = $this->find($id);
        if ($review->review_type === 'self') {
            throw ApiException::make('forbidden', 403);
        }
        $service->ensureEditable($review);
        $input = $request->validate(['strengths' => ['nullable', 'string', 'max:5000'], 'improvement_areas' => ['nullable', 'string', 'max:5000'],
            'comments' => ['nullable', 'string', 'max:5000'], 'scores' => ['nullable', 'array', 'max:200']]) + $request->all();
        $review = $service->saveScores($review, $input);

        return response()->json(['data' => $this->present($review, detailed: true)]);
    }

    public function submit(string $id): JsonResponse
    {
        $this->authorize('performance.manage');
        $review = $this->find($id);
        $this->doSubmit($review);

        return response()->json(['data' => $this->present($review->fresh(), detailed: true)]);
    }

    /** Version finale : après prise de connaissance ou contestation (calibrage au besoin). */
    public function finalize(string $id): JsonResponse
    {
        $this->authorize('performance.manage');
        $review = $this->find($id);
        if (! in_array($review->status, ['submitted', 'acknowledged', 'contested'], true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        $review->update(['status' => 'final']);
        $this->audit()->log('approve', 'performance_reviews', $review->id);

        return response()->json(['data' => $this->present($review->fresh(), detailed: true)]);
    }

    // ----------------------------------------------------------- portail de l'agent

    public function mine(): JsonResponse
    {
        $employeeId = $this->ownEmployee();
        $reviews = PerformanceReview::query()->with(['cycle', 'reviewer.person'])->where('employee_id', $employeeId)
            ->where(fn ($q) => $q->where('review_type', 'self')->orWhereIn('status', ['submitted', 'acknowledged', 'contested', 'final']))
            ->orderByDesc('created_at')->get();

        return response()->json(['data' => $reviews->map(fn ($r) => $this->present($r))->values()]);
    }

    public function showMine(string $id): JsonResponse
    {
        return response()->json(['data' => $this->present($this->findMine($id), detailed: true)]);
    }

    /** Auto-évaluation de l'agent pour une campagne en cours. */
    public function storeMine(Request $request): JsonResponse
    {
        $employeeId = $this->ownEmployee();
        $data = $request->validate(['performance_cycle_id' => ['required', 'uuid', $this->existsInOrg('performance_cycles')]]);
        $cycle = PerformanceCycle::query()->find($data['performance_cycle_id']);
        if (! in_array($cycle->status, ['in_progress', 'review'], true)) {
            throw ApiException::make('cycle_not_open', 409);
        }
        $review = PerformanceReview::query()->firstOrCreate(['performance_cycle_id' => $cycle->id, 'employee_id' => $employeeId, 'review_type' => 'self'],
            ['reviewer_employee_id' => $employeeId, 'status' => 'draft']);

        return response()->json(['data' => $this->present($review->fresh(), detailed: true)], 201);
    }

    public function scoresMine(Request $request, string $id, ReviewService $service): JsonResponse
    {
        $review = $this->findMine($id);
        if ($review->review_type !== 'self') {
            throw ApiException::make('forbidden', 403);
        }
        $service->ensureEditable($review);
        $input = $request->validate(['strengths' => ['nullable', 'string', 'max:5000'], 'improvement_areas' => ['nullable', 'string', 'max:5000'],
            'comments' => ['nullable', 'string', 'max:5000'], 'scores' => ['nullable', 'array', 'max:200']]) + $request->all();

        return response()->json(['data' => $this->present($service->saveScores($review, $input), detailed: true)]);
    }

    public function submitMine(string $id): JsonResponse
    {
        $review = $this->findMine($id);
        if ($review->review_type !== 'self') {
            throw ApiException::make('forbidden', 403);
        }
        $this->doSubmit($review);

        return response()->json(['data' => $this->present($review->fresh(), detailed: true)]);
    }

    /** Prise de connaissance (avec commentaire facultatif) ou contestation (commentaire obligatoire). */
    public function respondMine(Request $request, string $id, string $response): JsonResponse
    {
        $review = $this->findMine($id);
        $data = $request->validate(['employee_comment' => [$response === 'contest' ? 'required' : 'nullable', 'string', 'max:5000']]);
        if ($review->review_type === 'self' || $review->status !== 'submitted') {
            throw ApiException::make('invalid_transition', 409);
        }
        $review->update(['status' => $response === 'contest' ? 'contested' : 'acknowledged', 'acknowledged_at' => now(),
            'employee_comment' => $data['employee_comment'] ?? null]);
        $this->audit()->log('update', 'performance_reviews', $review->id, newValues: ['status' => $review->status]);

        return response()->json(['data' => $this->present($review->fresh(), detailed: true)]);
    }

    private function doSubmit(PerformanceReview $review): void
    {
        if ($review->status !== 'draft') {
            throw ApiException::make('invalid_transition', 409);
        }
        if (! $review->scores()->exists()) {
            throw ApiException::make('review_without_scores', 422);
        }
        $review->update(['status' => $review->review_type === 'self' ? 'final' : 'submitted', 'submitted_at' => now()]);
        $this->audit()->log('update', 'performance_reviews', $review->id, newValues: ['status' => $review->status]);
    }

    private function ownEmployee(): string
    {
        $employeeId = app(WorkflowService::class)->ownEmployeeId();
        if (! $employeeId) {
            throw ApiException::make('no_employee_record', 403);
        }

        return $employeeId;
    }

    private function findMine(string $id): PerformanceReview
    {
        $review = $this->find($id);
        $visible = $review->review_type === 'self' || in_array($review->status, ['submitted', 'acknowledged', 'contested', 'final'], true);
        if ($review->employee_id !== $this->ownEmployee() || ! $visible) {
            throw ApiException::make('not_found', 404);
        }

        return $review;
    }

    protected function present(Model $r, bool $detailed = false): array
    {
        /** @var PerformanceReview $r */
        $cycle = $r->cycle;
        $band = collect($cycle?->rating_scale['bands'] ?? [])->firstWhere('code', $r->overall_rating_code);
        $locale = app()->getLocale();
        $data = ['id' => $r->id, 'performance_cycle_id' => $r->performance_cycle_id, 'cycle' => self::ref($cycle),
            'employee_id' => $r->employee_id, 'employee' => $r->employee?->summary(), 'reviewer_employee_id' => $r->reviewer_employee_id,
            'reviewer' => $r->reviewer?->summary(), 'review_type' => $r->review_type, 'overall_score' => $r->overall_score,
            'rating_scale_max' => $cycle?->rating_scale['max'] ?? null, 'overall_rating_code' => $r->overall_rating_code,
            'overall_rating' => $band ? ($band['label'][$locale] ?? $band['label']['fr'] ?? $band['code']) : null,
            'strengths' => $r->strengths, 'improvement_areas' => $r->improvement_areas, 'comments' => $r->comments, 'employee_comment' => $r->employee_comment,
            'status' => $r->status, 'submitted_at' => $r->submitted_at?->toIso8601String(), 'acknowledged_at' => $r->acknowledged_at?->toIso8601String(),
            'editable' => $this->editable($r), 'label' => trim(($r->employee?->summary()['full_name'] ?? '').' · '.($cycle?->code ?? ''))];
        if ($detailed) {
            $scores = $r->scores()->get()->keyBy(fn ($s) => $s->performance_criterion_id ? 'criterion:'.$s->performance_criterion_id
                : ($s->performance_objective_id ? 'objective:'.$s->performance_objective_id : 'competency:'.$s->competency_id));
            $data['items'] = array_map(fn ($i) => $i + ['score' => $scores[$i['kind'].':'.$i['id']]->score ?? null,
                'given_weight' => $scores[$i['kind'].':'.$i['id']]->weight ?? null, 'comment' => $scores[$i['kind'].':'.$i['id']]->comment ?? null],
                app(ReviewService::class)->items($r));
        }

        return $data;
    }
}
