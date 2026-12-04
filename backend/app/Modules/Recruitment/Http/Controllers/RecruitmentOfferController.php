<?php

namespace App\Modules\Recruitment\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Core\Http\I18nRules;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\RecruitmentNeed;
use App\Modules\Recruitment\Models\RecruitmentOffer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Offres d'emploi bilingues (étape 3) : publication, clôture des candidatures, sélection,
 * classement final des candidats (étape 6) et achèvement une fois les postes pourvus.
 */
class RecruitmentOfferController extends CrudController
{
    private const TRANSITIONS = [
        'publish' => [['draft'], 'published'], 'close' => [['published'], 'closed'],
        'selection' => [['published', 'closed'], 'selection'], 'complete' => [['selection', 'closed'], 'completed'],
        'cancel' => [['draft', 'published', 'closed', 'selection'], 'cancelled'],
    ];

    protected function model(): string
    {
        return RecruitmentOffer::class;
    }

    protected function table(): string
    {
        return 'recruitment_offers';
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
        return ['title'];
    }

    protected function optionalI18nFields(): array
    {
        return ['description', 'requirements'];
    }

    protected function query(Request $request): Builder
    {
        $request->validate(['status' => ['nullable', Rule::in(RecruitmentOffer::STATUSES)]]);

        return RecruitmentOffer::query()->with(['position', 'need.department'])->withCount('applications')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('created_at');
    }

    protected function editable(Model $model): bool
    {
        return $model->status === 'draft';
    }

    protected function inUse(Model $model): bool
    {
        return $model->applications()->exists();
    }

    protected function rules(?Model $model): array
    {
        return I18nRules::for('description', max: 10000, sometimes: $model !== null)
            + I18nRules::for('requirements', required: false, max: 10000, sometimes: true) + [
                'recruitment_need_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('recruitment_needs')],
                'position_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('positions', true)],
                'contract_type_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('contract_types')],
                'site_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('sites')],
                'openings' => ['sometimes', 'nullable', 'integer', 'between:1,999'],
                'closes_at' => ['sometimes', 'nullable', 'date'],
            ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        if (! empty($data['recruitment_need_id'])) {
            $need = RecruitmentNeed::query()->find($data['recruitment_need_id']);
            if (! in_array($need->status, ['validated', 'in_recruitment'], true)) {
                throw ApiException::make('need_not_validated', 409);
            }
            $data['position_id'] ??= $need->position_id;
            $data['openings'] ??= $need->headcount;
        }
        if (array_key_exists('openings', $data) && $data['openings'] === null) {
            unset($data['openings']);
        }
        if ($model) {
            return $data;
        }

        return $data + ['status' => 'draft', 'created_by' => $this->tenant()->userId(), 'reference_number' => $this->nextReference()];
    }

    /** Référence : OFF-<AAAA>-<n° sur 5 chiffres>, unique dans l'institution. */
    private function nextReference(): string
    {
        $prefix = 'OFF-'.now()->year.'-';
        $last = RecruitmentOffer::query()->where('reference_number', 'like', $prefix.'%')->orderByDesc('reference_number')->value('reference_number');

        return $prefix.str_pad((string) ($last ? ((int) substr($last, strlen($prefix))) + 1 : 1), 5, '0', STR_PAD_LEFT);
    }

    public function transition(string $id, string $action): JsonResponse
    {
        $this->authorize('recruitment.manage');
        /** @var RecruitmentOffer $offer */
        $offer = $this->find($id);
        [$from, $to] = self::TRANSITIONS[$action];
        if (! in_array($offer->status, $from, true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        DB::transaction(function () use ($offer, $to) {
            $offer->update(['status' => $to] + ($to === 'published' ? ['published_at' => now()] : []));
            if ($to === 'published' && $offer->recruitment_need_id) {
                RecruitmentNeed::query()->whereKey($offer->recruitment_need_id)->where('status', 'validated')->update(['status' => 'in_recruitment']);
            }
        });
        $this->audit()->log('update', 'recruitment_offers', $offer->id, newValues: ['status' => $to]);

        return response()->json(['data' => $this->present($offer->fresh())]);
    }

    /**
     * Classement final : note consolidée = moyenne des évaluations notées, ramenées sur 100
     * (chaque note divisée par sa note maximale). Les candidatures écartées ne sont pas classées.
     */
    public function rank(string $id): JsonResponse
    {
        $this->authorize('recruitment.manage');
        $offer = $this->find($id);
        if (! in_array($offer->status, ['published', 'closed', 'selection'], true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        DB::transaction(function () use ($offer) {
            $applications = Application::query()->where('recruitment_offer_id', $offer->id)
                ->whereIn('status', ['shortlisted', 'tested', 'interviewed', 'ranked'])->with('evaluations')->get();
            $scored = [];
            foreach ($applications as $application) {
                $notes = $application->evaluations->filter(fn ($e) => $e->score !== null && (float) $e->max_score > 0)
                    ->map(fn ($e) => (float) $e->score / (float) $e->max_score * 100);
                $total = $notes->isEmpty() ? null : round($notes->avg(), 2);
                $application->update(['total_score' => $total, 'final_rank' => null]);
                if ($total !== null) {
                    $scored[] = $application;
                }
            }
            usort($scored, fn ($a, $b) => [(float) $b->total_score, $a->submitted_at] <=> [(float) $a->total_score, $b->submitted_at]);
            foreach ($scored as $i => $application) {
                $application->update(['final_rank' => $i + 1, 'status' => 'ranked']);
            }
            if ($offer->status !== 'selection') {
                $offer->update(['status' => 'selection']);
            }
        });
        $this->audit()->log('update', 'recruitment_offers', $offer->id, newValues: ['action' => 'rank']);

        return response()->json(['data' => $this->present($offer->fresh())]);
    }

    protected function present(Model $o): array
    {
        /** @var RecruitmentOffer $o */
        $hired = Application::query()->where('recruitment_offer_id', $o->id)->where('status', 'hired')->count();

        return ['id' => $o->id, 'reference_number' => $o->reference_number, 'title' => $o->title, 'title_display' => $o->translate('title'),
            'description' => $o->description, 'description_display' => $o->translate('description'),
            'requirements' => $o->requirements, 'requirements_display' => $o->requirements ? $o->translate('requirements') : null,
            'recruitment_need_id' => $o->recruitment_need_id, 'department' => self::ref($o->need?->department),
            'position_id' => $o->position_id, 'position' => self::ref($o->position, 'title'),
            'contract_type_id' => $o->contract_type_id, 'site_id' => $o->site_id, 'openings' => $o->openings, 'hired' => $hired,
            'published_at' => $o->published_at?->toIso8601String(), 'closes_at' => $o->closes_at?->toIso8601String(),
            'status' => $o->status, 'applications_count' => $o->applications_count ?? $o->applications()->count(),
            'editable' => $o->status === 'draft', 'label' => $o->reference_number.' · '.$o->translate('title')];
    }
}
