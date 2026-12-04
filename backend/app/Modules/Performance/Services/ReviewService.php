<?php

namespace App\Modules\Performance\Services;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Performance\Models\PerformanceCriterion;
use App\Modules\Performance\Models\PerformanceObjective;
use App\Modules\Performance\Models\PerformanceReview;
use App\Modules\Performance\Models\PerformanceReviewScore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Notes d'une évaluation : par critère, objectif ou compétence, sur l'échelle de la campagne.
 * Note globale = moyenne pondérée (poids saisi, sinon poids du critère ou de l'objectif, sinon 1),
 * appréciation déduite des seuils de la campagne.
 */
class ReviewService
{
    private const KINDS = ['criterion' => 'performance_criterion_id', 'objective' => 'performance_objective_id', 'competency' => 'competency_id'];

    public function __construct(private readonly RatingScale $scale) {}

    /** Éléments à noter : critères actifs et objectifs de l'agent (ou de ses unités) pour la campagne. */
    public function items(PerformanceReview $review): array
    {
        $criteria = PerformanceCriterion::query()->where('is_active', true)->orderBy('code')->get()
            ->map(fn ($c) => ['kind' => 'criterion', 'id' => $c->id, 'label' => $c->translate('name'), 'weight' => $c->default_weight]);
        $departments = DB::table('employee_assignments')->where('employee_id', $review->employee_id)->where('status', 'active')->pluck('department_id');
        $objectives = PerformanceObjective::query()->where('performance_cycle_id', $review->performance_cycle_id)->where('status', '!=', 'cancelled')
            ->where(fn ($q) => $q->where('employee_id', $review->employee_id)->orWhereIn('department_id', $departments))->orderBy('created_at')->get()
            ->map(fn ($o) => ['kind' => 'objective', 'id' => $o->id, 'label' => $o->title, 'weight' => $o->weight,
                'achievement_rate' => $o->achievement_rate, 'target_value' => $o->target_value]);

        return [...$criteria, ...$objectives];
    }

    /**
     * Enregistre les notes (remplace les précédentes). Entrée : clés score_<type>_<id>,
     * weight_<type>_<id>, comment_<type>_<id> (formulaire) ou tableau scores [{type, id, score...}].
     */
    public function saveScores(PerformanceReview $review, array $input): PerformanceReview
    {
        $max = $this->scale->max($review->cycle);
        $rows = [];
        foreach ($input['scores'] ?? [] as $s) {
            $rows[] = ['kind' => $s['type'] ?? '', 'id' => $s['id'] ?? '', 'score' => $s['score'] ?? null, 'weight' => $s['weight'] ?? null, 'comment' => $s['comment'] ?? null];
        }
        foreach ($input as $key => $value) {
            if (preg_match('/^score_(criterion|objective|competency)_([0-9a-f-]{36})$/', $key, $m) && $value !== null && $value !== '') {
                $rows[] = ['kind' => $m[1], 'id' => $m[2], 'score' => $value, 'weight' => $input["weight_{$m[1]}_{$m[2]}"] ?? null,
                    'comment' => $input["comment_{$m[1]}_{$m[2]}"] ?? null];
            }
        }
        $allowed = collect($this->items($review))->map(fn ($i) => $i['kind'].':'.$i['id'])->all();
        $errors = [];
        foreach ($rows as $i => $r) {
            if (! isset(self::KINDS[$r['kind']]) || ! Str::isUuid($r['id'])
                || ($r['kind'] !== 'competency' && ! in_array($r['kind'].':'.$r['id'], $allowed, true))) {
                $errors["scores.{$i}"] = [__('validation.exists', ['attribute' => __('validation.attributes.score')])];
            } elseif (! is_numeric($r['score']) || $r['score'] < 0 || $r['score'] > $max) {
                $errors["scores.{$i}"] = [__('validation.between.numeric', ['attribute' => __('validation.attributes.score'), 'min' => 0, 'max' => $max])];
            } elseif ($r['weight'] !== null && $r['weight'] !== '' && (! is_numeric($r['weight']) || $r['weight'] < 0)) {
                $errors["scores.{$i}"] = [__('validation.numeric', ['attribute' => __('validation.attributes.weight')])];
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($review, $rows, $input) {
            PerformanceReviewScore::query()->where('performance_review_id', $review->id)->delete();
            $defaults = collect($this->items($review))->keyBy(fn ($i) => $i['kind'].':'.$i['id']);
            $sum = 0.0;
            $weights = 0.0;
            foreach ($rows as $r) {
                $weight = ($r['weight'] !== null && $r['weight'] !== '') ? (float) $r['weight'] : $defaults[$r['kind'].':'.$r['id']]['weight'] ?? null;
                PerformanceReviewScore::create([self::KINDS[$r['kind']] => $r['id'], 'performance_review_id' => $review->id,
                    'score' => (float) $r['score'], 'weight' => $weight, 'comment' => $r['comment'] ?: null]);
                $w = $weight ?? 1.0;
                $sum += (float) $r['score'] * $w;
                $weights += $w;
            }
            $overall = $weights > 0 ? round($sum / $weights, 2) : null;
            $review->update(array_intersect_key($input, array_flip(['strengths', 'improvement_areas', 'comments'])) + [
                'overall_score' => $overall, 'overall_rating_code' => $this->scale->bandFor($review->cycle, $overall)]);

            return $review->fresh();
        });
    }

    public function ensureEditable(PerformanceReview $review): void
    {
        if ($review->status !== 'draft') {
            throw ApiException::make('locked', 409);
        }
        if (! in_array($review->cycle->status, ['in_progress', 'review'], true)) {
            throw ApiException::make('cycle_not_open', 409);
        }
    }
}
