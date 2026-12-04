<?php

namespace App\Modules\Workflow\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Workflow\Models\WorkflowStep;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Étapes ordonnées d'un circuit : avis du chef de service, contrôle RH, décision de l'autorité... */
class WorkflowStepController extends CrudController
{
    protected function model(): string
    {
        return WorkflowStep::class;
    }

    protected function table(): string
    {
        return 'workflow_steps';
    }

    protected function viewPermission(): string
    {
        return 'settings.manage';
    }

    protected function managePermission(): string
    {
        return 'settings.manage';
    }

    protected function hasCode(): bool
    {
        return false;
    }

    protected function query(Request $request): Builder
    {
        $request->validate(['workflow_definition_id' => ['nullable', 'uuid']]);

        return WorkflowStep::query()->with('definition')
            ->when($request->query('workflow_definition_id'), fn ($q, $id) => $q->where('workflow_definition_id', $id))
            ->orderBy('workflow_definition_id')->orderBy('step_order');
    }

    protected function rules(?Model $model): array
    {
        $org = $this->tenant()->organizationId();

        return [
            'workflow_definition_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('workflow_definitions')],
            'step_order' => [$model ? 'sometimes' : 'required', 'integer', 'between:1,20'],
            'approver_type' => [$model ? 'sometimes' : 'required', Rule::in(WorkflowStep::APPROVERS)],
            'approver_role_id' => ['sometimes', 'nullable', 'required_if:approver_type,role', 'uuid',
                Rule::exists('roles', 'id')->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $org))],
            'approver_user_id' => ['sometimes', 'nullable', 'required_if:approver_type,user', 'uuid',
                Rule::exists('user_organizations', 'user_id')->where('organization_id', $org)],
            'action_kind' => ['sometimes', Rule::in(WorkflowStep::KINDS)],
            'sla_hours' => ['sometimes', 'nullable', 'integer', 'between:1,8760'],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        /** @var WorkflowStep|null $model */
        $definition = $model?->workflow_definition_id ?? $data['workflow_definition_id'];
        if (isset($data['step_order']) && WorkflowStep::query()->where('workflow_definition_id', $definition)->where('step_order', $data['step_order'])
            ->when($model, fn ($q) => $q->where('id', '<>', $model->id))->exists()) {
            throw ApiException::make('validation_failed', 422, ['step_order' => [__('api.errors.step_order_taken')]]);
        }

        return $data;
    }

    protected function present(Model $s): array
    {
        /** @var WorkflowStep $s */
        $s->loadMissing('definition');

        return [
            'id' => $s->id, 'workflow_definition_id' => $s->workflow_definition_id, 'workflow_definition' => self::ref($s->definition),
            'step_order' => $s->step_order, 'name' => $s->name, 'name_display' => $s->translate('name'), 'approver_type' => $s->approver_type,
            'approver_role_id' => $s->approver_role_id, 'approver_user_id' => $s->approver_user_id, 'action_kind' => $s->action_kind,
            'sla_hours' => $s->sla_hours, 'label' => $s->translate('name'),
        ];
    }
}
