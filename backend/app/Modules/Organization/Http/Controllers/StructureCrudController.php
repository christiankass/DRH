<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Modules\Core\Http\CrudController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Socle commun des référentiels de structure (M02) de l'institution active : consultation avec
 * organizations.view, écriture avec organizations.manage. Codes uniques par institution ;
 * suppression refusée (409 in_use) tant que l'élément est référencé.
 */
abstract class StructureCrudController extends CrudController
{
    protected function viewPermission(): string
    {
        return 'organizations.view';
    }

    protected function managePermission(): string
    {
        return 'organizations.manage';
    }

    /** Référentiels de taille modeste : 100 éléments par page par défaut. */
    public function index(Request $request): JsonResponse
    {
        if (! $request->has('per_page')) {
            $request->query->set('per_page', 100);
        }

        return parent::index($request);
    }

    /** Ancien point d'extension des référentiels de structure. */
    protected function validateBusiness(array $data, ?Model $model): void {}

    protected function prepare(array $data, ?Model $model): array
    {
        $this->validateBusiness($data, $model);

        return $data;
    }
}
