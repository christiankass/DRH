<?php

namespace App\Modules\Career\Http\Controllers;

use App\Modules\Career\Models\ContractType;
use App\Modules\Core\Http\CrudController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Types d'engagement et statuts (D-STAT-1) paramétrés par l'institution. */
class ContractTypeController extends CrudController
{
    protected function model(): string
    {
        return ContractType::class;
    }

    protected function table(): string
    {
        return 'contract_types';
    }

    protected function viewPermission(): string
    {
        return 'contracts.view';
    }

    protected function managePermission(): string
    {
        return 'contracts.manage';
    }

    protected function rules(?Model $model): array
    {
        return ['has_end_date' => ['sometimes', 'boolean'], 'is_statutory' => ['sometimes', 'boolean']];
    }

    protected function inUse(Model $model): bool
    {
        return DB::table('employment_contracts')->where('contract_type_id', $model->getKey())->exists();
    }

    protected function present(Model $type): array
    {
        /** @var ContractType $type */
        return [
            'id' => $type->id, 'code' => $type->code, 'name' => $type->name, 'name_display' => $type->translate('name'),
            'has_end_date' => $type->has_end_date, 'is_statutory' => $type->is_statutory,
        ];
    }
}
