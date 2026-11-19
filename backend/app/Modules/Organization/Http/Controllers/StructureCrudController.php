<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\I18nRules;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Socle commun des référentiels de structure (M02) de l'institution active : consultation avec
 * organizations.view, écriture avec organizations.manage. Codes uniques par institution ;
 * suppression refusée (409 in_use) tant que l'élément est référencé.
 */
abstract class StructureCrudController extends Controller
{
    /** @return class-string<Model> */
    abstract protected function model(): string;

    /** Table SQL (pour la règle d'unicité du code). */
    abstract protected function table(): string;

    /** @return array<string, list<mixed>> Règles propres à la ressource ($id = null à la création). */
    abstract protected function rules(?Model $model): array;

    abstract protected function present(Model $model): array;

    /** Libellé(s) bilingue(s) de la ressource. @return list<string> */
    protected function i18nFields(): array
    {
        return ['name'];
    }

    /** Libellés bilingues facultatifs (règles fournies par rules()). @return list<string> */
    protected function optionalI18nFields(): array
    {
        return [];
    }

    protected function query(Request $request): Builder
    {
        return ($this->model())::query()->orderBy('code');
    }

    /** L'élément est-il encore référencé (suppression refusée) ? */
    protected function inUse(Model $model): bool
    {
        return false;
    }

    /** Contrôles métier supplémentaires avant écriture. */
    protected function validateBusiness(array $data, ?Model $model): void {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('organizations.view');
        // Référentiels de taille modeste : 100 éléments par page par défaut, 500 au plus.
        $perPage = min(max((int) $request->query('per_page', 100), 1), 500);
        $page = $this->query($request)->paginate($perPage);

        return response()->json([
            'data' => $page->getCollection()->map(fn ($m) => $this->present($m))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $this->authorize('organizations.view');

        return response()->json(['data' => $this->present($this->find($id))]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('organizations.manage');
        $data = $this->validated($request, null);
        $this->validateBusiness($data, null);
        $model = DB::transaction(fn () => ($this->model())::create($data));

        return response()->json(['data' => $this->present($model->fresh())], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $this->authorize('organizations.manage');
        $model = $this->find($id);
        $data = $this->validated($request, $model);
        $this->validateBusiness($data, $model);
        DB::transaction(fn () => $model->fill($data)->save());

        return response()->json(['data' => $this->present($model->fresh())]);
    }

    public function destroy(string $id): Response
    {
        $this->authorize('organizations.manage');
        $model = $this->find($id);
        if ($this->inUse($model)) {
            throw ApiException::make('in_use', 409);
        }
        $model->delete();

        return response()->noContent();
    }

    protected function find(string $id): Model
    {
        if (! Str::isUuid($id)) {
            throw ApiException::make('not_found', 404);
        }

        return ($this->model())::query()->findOrFail($id);
    }

    private function validated(Request $request, ?Model $model): array
    {
        $creating = $model === null;
        $rules = [
            'code' => [...($creating ? ['required'] : ['sometimes']), 'string', 'max:30', 'regex:/^[A-Za-z0-9_.\-\/]+$/',
                Rule::unique($this->table(), 'code')
                    ->where('organization_id', app(TenantContext::class)->organizationId())
                    ->ignore($model?->getKey())],
        ];
        foreach ($this->i18nFields() as $field) {
            $rules += I18nRules::for($field, sometimes: ! $creating);
        }
        $data = $request->validate($rules + $this->rules($model), [
            'code.unique' => __('api.errors.duplicate_code'),
        ]);
        foreach ([...$this->i18nFields(), ...$this->optionalI18nFields()] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = I18nRules::clean($data[$field]);
            }
        }

        // Les sous-clés (name.fr...) ne sont pas des colonnes.
        return array_filter($data, fn ($k) => ! str_contains($k, '.'), ARRAY_FILTER_USE_KEY);
    }
}
