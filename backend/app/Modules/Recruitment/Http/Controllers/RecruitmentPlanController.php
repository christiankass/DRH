<?php

namespace App\Modules\Recruitment\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Recruitment\Models\RecruitmentPlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Plans de recrutement annuels (planification des effectifs) : brouillon, soumis, approuvé, clos. */
class RecruitmentPlanController extends CrudController
{
    private const TRANSITIONS = ['submit' => ['draft', 'submitted'], 'approve' => ['submitted', 'approved'], 'close' => ['approved', 'closed']];

    protected function model(): string
    {
        return RecruitmentPlan::class;
    }

    protected function table(): string
    {
        return 'recruitment_plans';
    }

    protected function viewPermission(): string
    {
        return 'recruitment.view';
    }

    protected function managePermission(): string
    {
        return 'recruitment.manage';
    }

    protected function query(Request $request): Builder
    {
        return RecruitmentPlan::query()->withCount('needs')->orderByDesc('fiscal_year')->orderBy('code');
    }

    protected function editable(Model $model): bool
    {
        return $model->status === 'draft';
    }

    protected function inUse(Model $model): bool
    {
        return $model->needs()->exists();
    }

    protected function rules(?Model $model): array
    {
        return ['fiscal_year' => [$model ? 'sometimes' : 'required', 'integer', 'between:2000,2100']];
    }

    public function transition(string $id, string $action): JsonResponse
    {
        $this->authorize('recruitment.manage');
        $plan = $this->find($id);
        [$from, $to] = self::TRANSITIONS[$action] ?? throw ApiException::make('not_found', 404);
        if ($plan->status !== $from) {
            throw ApiException::make('invalid_transition', 409);
        }
        $plan->update(['status' => $to] + ($to === 'approved' ? ['approved_by' => $this->tenant()->userId(), 'approved_at' => now()] : []));
        $this->audit()->log($action === 'approve' ? 'approve' : 'update', 'recruitment_plans', $plan->id, newValues: ['status' => $to]);

        return response()->json(['data' => $this->present($plan->fresh())]);
    }

    protected function present(Model $p): array
    {
        /** @var RecruitmentPlan $p */
        $headcount = (int) DB::table('recruitment_needs')->where('recruitment_plan_id', $p->id)->whereNotIn('status', ['rejected', 'cancelled'])->sum('headcount');

        return ['id' => $p->id, 'code' => $p->code, 'name' => $p->name, 'name_display' => $p->translate('name'), 'fiscal_year' => $p->fiscal_year,
            'status' => $p->status, 'approved_at' => $p->approved_at?->toIso8601String(), 'needs_count' => $p->needs_count ?? $p->needs()->count(),
            'headcount' => $headcount, 'editable' => $p->status === 'draft'];
    }
}
