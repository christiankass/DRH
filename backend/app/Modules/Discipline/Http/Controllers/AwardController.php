<?php

namespace App\Modules\Discipline\Http\Controllers;

use App\Modules\Core\Http\CrudController;
use App\Modules\Discipline\Models\Award;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Distinctions, décorations et félicitations attribuées aux agents. */
class AwardController extends CrudController
{
    protected function model(): string
    {
        return Award::class;
    }

    protected function table(): string
    {
        return 'awards';
    }

    protected function viewPermission(): string
    {
        return 'discipline.view';
    }

    protected function managePermission(): string
    {
        return 'discipline.manage';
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
        $request->validate(['employee_id' => ['nullable', 'uuid'], 'award_type_id' => ['nullable', 'uuid']]);

        return Award::query()->with(['employee.person', 'awardType'])
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('award_type_id'), fn ($q, $id) => $q->where('award_type_id', $id))
            ->orderByDesc('award_date');
    }

    protected function rules(?Model $model): array
    {
        $p = $model ? 'sometimes' : 'required';

        return [
            'employee_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('employees', true)],
            'award_type_id' => [$p, 'uuid', Rule::exists('reference_values', 'id')->where('domain', 'award_type')
                ->where('organization_id', $this->tenant()->organizationId())],
            'award_date' => [$p, 'date', 'before_or_equal:today'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'authority' => ['sometimes', 'nullable', 'string', 'max:150'],
        ];
    }

    protected function present(Model $a): array
    {
        /** @var Award $a */
        return ['id' => $a->id, 'employee_id' => $a->employee_id, 'employee' => $a->employee?->summary(), 'award_type_id' => $a->award_type_id,
            'award_type' => $a->awardType ? ['id' => $a->awardType->id, 'code' => $a->awardType->code, 'name_display' => $a->awardType->translate('label')] : null,
            'award_date' => $a->award_date?->toDateString(), 'reason' => $a->reason, 'authority' => $a->authority,
            'label' => ($a->awardType?->translate('label') ?? '').' · '.($a->employee?->summary()['full_name'] ?? '')];
    }
}
