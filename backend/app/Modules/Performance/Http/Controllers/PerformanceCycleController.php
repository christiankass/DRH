<?php

namespace App\Modules\Performance\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Performance\Models\PerformanceCycle;
use App\Modules\Performance\Services\RatingScale;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Campagnes d'évaluation : fixation des objectifs, suivi, évaluations, clôture. */
class PerformanceCycleController extends CrudController
{
    private const TRANSITIONS = ['objectives' => [['planned'], 'objectives_setting'], 'start' => [['planned', 'objectives_setting'], 'in_progress'],
        'review' => [['in_progress'], 'review'], 'close' => [['review'], 'closed']];

    protected function model(): string
    {
        return PerformanceCycle::class;
    }

    protected function table(): string
    {
        return 'performance_cycles';
    }

    protected function viewPermission(): string
    {
        return 'performance.view';
    }

    protected function managePermission(): string
    {
        return 'performance.manage';
    }

    protected function query(Request $request): Builder
    {
        return PerformanceCycle::query()->withCount('reviews')->orderByDesc('period_start');
    }

    protected function editable(Model $model): bool
    {
        return $model->status !== 'closed';
    }

    protected function inUse(Model $model): bool
    {
        return $model->reviews()->exists() || $model->objectives()->exists();
    }

    protected function rules(?Model $model): array
    {
        $p = $model ? 'sometimes' : 'required';

        return [
            'period_start' => [$p, 'date'],
            'period_end' => [$p, 'date', 'after_or_equal:period_start'],
            'rating_scale_max' => ['sometimes', 'nullable', 'numeric', 'gt:0', 'max:1000'],
            'rating_bands' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        if (array_key_exists('rating_scale_max', $data) || array_key_exists('rating_bands', $data)) {
            $scale = $model?->rating_scale ?? [];
            if (array_key_exists('rating_scale_max', $data)) {
                $scale['max'] = $data['rating_scale_max'] !== null ? (float) $data['rating_scale_max'] : null;
            }
            if (array_key_exists('rating_bands', $data)) {
                $scale['bands'] = $data['rating_bands'] ? RatingScale::parseBands($data['rating_bands']) : [];
            }
            $data['rating_scale'] = array_filter($scale, fn ($v) => $v !== null);
        }
        unset($data['rating_scale_max'], $data['rating_bands']);

        return $model ? $data : $data + ['status' => 'planned'];
    }

    public function transition(string $id, string $action): JsonResponse
    {
        $this->authorize('performance.manage');
        $cycle = $this->find($id);
        [$from, $to] = self::TRANSITIONS[$action];
        if (! in_array($cycle->status, $from, true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        $cycle->update(['status' => $to]);
        $this->audit()->log('update', 'performance_cycles', $cycle->id, newValues: ['status' => $to]);

        return response()->json(['data' => $this->present($cycle->fresh())]);
    }

    protected function present(Model $c): array
    {
        /** @var PerformanceCycle $c */
        $scale = $c->rating_scale ?? [];
        $locale = app()->getLocale();

        return ['id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'name_display' => $c->translate('name'),
            'period_start' => $c->period_start?->toDateString(), 'period_end' => $c->period_end?->toDateString(), 'status' => $c->status,
            'rating_scale' => $scale, 'rating_scale_max' => $scale['max'] ?? null,
            'rating_bands' => implode("\n", array_map(fn ($b) => implode(';', [$b['code'], $b['min'], $b['label']['fr'] ?? '', $b['label']['en'] ?? '']), $scale['bands'] ?? [])),
            'rating_bands_label' => implode(' · ', array_map(fn ($b) => ($b['label'][$locale] ?? $b['label']['fr'] ?? $b['code']).' ≥ '.$b['min'], $scale['bands'] ?? [])),
            'reviews_count' => $c->reviews_count ?? $c->reviews()->count(), 'editable' => $c->status !== 'closed'];
    }
}
