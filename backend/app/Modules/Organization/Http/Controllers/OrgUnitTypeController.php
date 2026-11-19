<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Modules\Organization\Models\OrgUnitType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Niveaux de structure (direction générale, direction, division, service...) propres à l'institution. */
class OrgUnitTypeController extends StructureCrudController
{
    protected function model(): string
    {
        return OrgUnitType::class;
    }

    protected function table(): string
    {
        return 'org_unit_types';
    }

    protected function query(Request $request): Builder
    {
        return OrgUnitType::query()->orderBy('hierarchy_level')->orderBy('code');
    }

    protected function rules(?Model $model): array
    {
        return ['hierarchy_level' => [$model ? 'sometimes' : 'required', 'integer', 'between:1,10']];
    }

    protected function inUse(Model $model): bool
    {
        return DB::table('departments')->where('org_unit_type_id', $model->getKey())->exists();
    }

    protected function present(Model $type): array
    {
        /** @var OrgUnitType $type */
        return [
            'id' => $type->id,
            'code' => $type->code,
            'name' => $type->name,
            'name_display' => $type->translate('name'),
            'hierarchy_level' => $type->hierarchy_level,
            'units_count' => DB::table('departments')->where('org_unit_type_id', $type->id)->whereNull('deleted_at')->count(),
        ];
    }
}
