<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Models\TeamMember;
use App\Modules\Core\Http\CrudController;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Membres des équipes et disponibilité pour la mobilisation rapide. */
class TeamMemberController extends CrudController
{
    protected function model(): string
    {
        return TeamMember::class;
    }

    protected function table(): string
    {
        return 'team_members';
    }

    protected function viewPermission(): string
    {
        return 'attendance.view';
    }

    protected function managePermission(): string
    {
        return 'attendance.manage';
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
        $request->validate(['team_id' => ['nullable', 'uuid'], 'employee_id' => ['nullable', 'uuid'], 'availability' => ['nullable', Rule::in(TeamMember::AVAILABILITY)]]);

        return TeamMember::query()->with(['team', 'employee.person'])
            ->when($request->query('team_id'), fn ($q, $id) => $q->where('team_id', $id))
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('availability'), fn ($q, $a) => $q->where('availability', $a))
            ->when(! $request->boolean('include_past'), fn ($q) => $q->where(fn ($w) => $w->whereNull('end_date')->orWhere('end_date', '>=', now()->toDateString())))
            ->orderByDesc('start_date');
    }

    protected function rules(?Model $model): array
    {
        $p = $model ? 'sometimes' : 'required';

        return [
            'team_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('teams')],
            'employee_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('employees', true)],
            'team_role' => ['sometimes', 'nullable', 'string', 'max:60'],
            'start_date' => [$p, 'date'],
            'end_date' => ['sometimes', 'nullable', 'date', 'after_or_equal:start_date'],
            'availability' => ['sometimes', Rule::in(TeamMember::AVAILABILITY)],
        ];
    }

    protected function present(Model $m): array
    {
        /** @var TeamMember $m */
        $m->loadMissing(['team', 'employee.person']);

        return [
            'id' => $m->id, 'team' => self::ref($m->team), 'team_id' => $m->team_id, 'employee' => $m->employee?->summary(),
            'employee_id' => $m->employee_id, 'team_role' => $m->team_role, 'start_date' => $m->start_date?->toDateString(),
            'end_date' => $m->end_date?->toDateString(), 'availability' => $m->availability, 'label' => $m->employee?->person?->fullName(),
        ];
    }
}
