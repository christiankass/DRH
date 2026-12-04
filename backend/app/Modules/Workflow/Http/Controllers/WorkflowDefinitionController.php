<?php

namespace App\Modules\Workflow\Http\Controllers;

use App\Modules\Core\Http\CrudController;
use App\Modules\Workflow\Models\WorkflowDefinition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Circuits de validation de l'institution (D-CONG-2, D-PAIE-5) : type d'objet, conditions
 * d'application (durée, type de congé) et étapes. Sans circuit, la décision revient en une
 * étape aux titulaires de la permission de validation du module.
 */
class WorkflowDefinitionController extends CrudController
{
    protected function model(): string
    {
        return WorkflowDefinition::class;
    }

    protected function table(): string
    {
        return 'workflow_definitions';
    }

    protected function viewPermission(): string
    {
        return 'settings.manage';
    }

    protected function managePermission(): string
    {
        return 'settings.manage';
    }

    protected function codeMax(): int
    {
        return 60;
    }

    protected function query(Request $request): Builder
    {
        return WorkflowDefinition::query()->withCount('steps')
            ->when($request->query('subject_type'), fn ($q, $s) => $q->where('subject_type', $s))->orderBy('subject_type')->orderBy('code');
    }

    protected function rules(?Model $model): array
    {
        return [
            'subject_type' => [$model ? 'sometimes' : 'required', Rule::in(WorkflowDefinition::SUBJECTS)],
            'is_active' => ['sometimes', 'boolean'],
            'condition_leave_type_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('leave_types')],
            'condition_min_days' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'condition_max_days' => ['sometimes', 'nullable', 'numeric', 'min:0'],
        ];
    }

    /** Conditions saisies champ par champ, enregistrées en JSON. */
    protected function prepare(array $data, ?Model $model): array
    {
        $conditions = $model?->conditions ?? [];
        foreach (['condition_leave_type_id' => 'leave_type_ids', 'condition_min_days' => 'min_days', 'condition_max_days' => 'max_days'] as $field => $key) {
            if (array_key_exists($field, $data)) {
                $value = $data[$field];
                unset($data[$field]);
                if ($value === null || $value === '') {
                    unset($conditions[$key]);
                } else {
                    $conditions[$key] = $key === 'leave_type_ids' ? [$value] : (float) $value;
                }
            }
        }
        $data['conditions'] = $conditions;

        return $data;
    }

    protected function inUse(Model $model): bool
    {
        return DB::table('workflow_instances')->where('workflow_definition_id', $model->getKey())->exists()
            || DB::table('leave_types')->where('workflow_definition_id', $model->getKey())->exists();
    }

    protected function present(Model $d): array
    {
        /** @var WorkflowDefinition $d */
        $c = $d->conditions ?? [];

        return [
            'id' => $d->id, 'code' => $d->code, 'subject_type' => $d->subject_type, 'name' => $d->name, 'name_display' => $d->translate('name'),
            'version' => $d->version, 'is_active' => $d->is_active, 'conditions' => (object) $c,
            'condition_leave_type_id' => $c['leave_type_ids'][0] ?? null, 'condition_min_days' => $c['min_days'] ?? null, 'condition_max_days' => $c['max_days'] ?? null,
            'steps_count' => $d->steps_count ?? $d->steps()->count(),
            'steps' => $d->steps()->orderBy('step_order')->get()->map(fn ($s) => ['id' => $s->id, 'step_order' => $s->step_order,
                'name_display' => $s->translate('name'), 'approver_type' => $s->approver_type, 'action_kind' => $s->action_kind])->values(),
        ];
    }
}
