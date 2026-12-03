<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Models\Team;
use App\Modules\Core\Http\CrudController;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Équipes opérationnelles : rotations, cellules d'urgence, intervention rapide (COUSP). */
class TeamController extends CrudController
{
    protected function model(): string
    {
        return Team::class;
    }

    protected function table(): string
    {
        return 'teams';
    }

    protected function viewPermission(): string
    {
        return 'attendance.view';
    }

    protected function managePermission(): string
    {
        return 'attendance.manage';
    }

    protected function query(Request $request): Builder
    {
        return Team::query()->with('department')->withCount(['members' => fn ($q) => $q->where(fn ($w) => $w->whereNull('end_date')->orWhere('end_date', '>=', now()->toDateString()))])
            ->when($request->query('team_type'), fn ($q, $t) => $q->where('team_type', $t))->orderBy('code');
    }

    protected function rules(?Model $model): array
    {
        return [
            'team_type' => [$model ? 'sometimes' : 'required', Rule::in(Team::TYPES)],
            'department_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('departments', true)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function inUse(Model $model): bool
    {
        return DB::table('team_members')->where('team_id', $model->getKey())->exists()
            || DB::table('shift_assignments')->where('team_id', $model->getKey())->exists();
    }

    protected function present(Model $t): array
    {
        /** @var Team $t */
        return [
            'id' => $t->id, 'code' => $t->code, 'name' => $t->name, 'name_display' => $t->translate('name'), 'team_type' => $t->team_type,
            'department' => self::ref($t->department), 'department_id' => $t->department_id, 'is_active' => $t->is_active,
            'members_count' => $t->members_count ?? $t->members()->count(),
        ];
    }
}
