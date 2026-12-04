<?php

namespace App\Modules\Core\Http;

use App\Http\Controllers\Controller;
use App\Modules\Core\Exceptions\ApiException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Socle commun des ressources simples d'un module (référentiels et fiches) de l'institution
 * active : liste paginée, fiche, création, modification, suppression protégée.
 *
 * Chaque contrôleur déclare son modèle, ses permissions (consultation / gestion), ses règles de
 * validation et sa présentation JSON. Les codes, s'il y en a, sont uniques par institution ;
 * la suppression est refusée (409 in_use) tant que l'élément est référencé.
 * Les règles métier plus riches (calculs, circuits de validation) vivent dans les services.
 */
abstract class CrudController extends Controller
{
    /** @return class-string<Model> */
    abstract protected function model(): string;

    /** Table SQL (règle d'unicité du code). */
    abstract protected function table(): string;

    /** Permission de consultation. */
    abstract protected function viewPermission(): string;

    /** Permission de création, modification et suppression. */
    abstract protected function managePermission(): string;

    /** @return array<string, list<mixed>> Règles propres à la ressource ($model = null à la création). */
    abstract protected function rules(?Model $model): array;

    abstract protected function present(Model $model): array;

    /** La ressource a-t-elle un code unique par institution ? */
    protected function hasCode(): bool
    {
        return true;
    }

    protected function codeMax(): int
    {
        return 30;
    }

    /** Libellé(s) bilingue(s) obligatoires de la ressource. @return list<string> */
    protected function i18nFields(): array
    {
        return ['name'];
    }

    /** Libellés bilingues facultatifs (règles fournies par rules()). @return list<string> */
    protected function optionalI18nFields(): array
    {
        return [];
    }

    /** Consultation journalisée comme donnée sensible (RG010, §8). */
    protected function sensitive(): bool
    {
        return false;
    }

    protected function query(Request $request): Builder
    {
        return ($this->model())::query()->when($this->hasCode(), fn ($q) => $q->orderBy('code'));
    }

    /** L'élément est-il encore référencé (suppression refusée) ? */
    protected function inUse(Model $model): bool
    {
        return false;
    }

    /** L'élément peut-il encore être modifié (par exemple : pas après validation) ? */
    protected function editable(Model $model): bool
    {
        return true;
    }

    /** Contrôles métier supplémentaires avant écriture ; peut compléter les données. */
    protected function prepare(array $data, ?Model $model): array
    {
        return $data;
    }

    /** Traitement après écriture (dans la transaction). */
    protected function saved(Model $model, array $data, bool $created): void {}

    /** Champ unique supplémentaire de l'unicité du code (ex. domaine d'une liste de valeurs). */
    protected function codeScope(): array
    {
        return [];
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorize($this->viewPermission());
        $perPage = min(max((int) $request->query('per_page', 50), 1), 500);
        $page = $this->query($request)->paginate($perPage);
        if ($this->sensitive()) {
            $this->audit()->log('view', $this->table(), null, sensitive: true);
        }

        return response()->json([
            'data' => $page->getCollection()->map(fn ($m) => $this->present($m))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $this->authorize($this->viewPermission());
        $model = $this->find($id);
        if ($this->sensitive()) {
            $this->audit()->log('view', $this->table(), $model->getKey(), sensitive: true);
        }

        return response()->json(['data' => $this->present($model)]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize($this->managePermission());
        $data = $this->prepare($this->validated($request, null), null);
        $model = DB::transaction(function () use ($data) {
            $model = ($this->model())::create($data);
            $this->saved($model, $data, true);

            return $model;
        });

        return response()->json(['data' => $this->present($model->fresh())], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $this->authorize($this->managePermission());
        $model = $this->find($id);
        if (! $this->editable($model)) {
            throw ApiException::make('locked', 409);
        }
        $data = $this->prepare($this->validated($request, $model), $model);
        DB::transaction(function () use ($model, $data) {
            $model->fill($data)->save();
            $this->saved($model, $data, false);
        });

        return response()->json(['data' => $this->present($model->fresh())]);
    }

    public function destroy(string $id): Response
    {
        $this->authorize($this->managePermission());
        $model = $this->find($id);
        if (! $this->editable($model)) {
            throw ApiException::make('locked', 409);
        }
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

    protected function validated(Request $request, ?Model $model): array
    {
        $creating = $model === null;
        $rules = [];
        if ($this->hasCode()) {
            $unique = Rule::unique($this->table(), 'code')
                ->where('organization_id', $this->tenant()->organizationId())
                ->ignore($model?->getKey());
            foreach ($this->codeScope() as $column => $value) {
                $unique->where($column, $value);
            }
            $rules['code'] = [...($creating ? ['required'] : ['sometimes']), 'string', 'max:'.$this->codeMax(), 'regex:/^[A-Za-z0-9_.\-\/]+$/', $unique];
        }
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

        // Les sous-clés (name.fr, lines.0.x...) ne sont pas des colonnes.
        return array_filter($data, fn ($k) => ! str_contains($k, '.'), ARRAY_FILTER_USE_KEY);
    }

    /** Règle « existe dans l'institution active » pour une clé étrangère. */
    protected function existsInOrg(string $table, bool $softDeletes = false): Exists
    {
        $rule = Rule::exists($table, 'id')->where('organization_id', $this->tenant()->organizationId());

        return $softDeletes ? $rule->whereNull('deleted_at') : $rule;
    }

    /** Présentation courte d'un élément lié {id, code, name_display}. */
    protected static function ref(?Model $model, string $label = 'name'): ?array
    {
        if (! $model) {
            return null;
        }

        return array_filter([
            'id' => $model->getKey(),
            'code' => $model->getAttribute('code'),
            'name_display' => method_exists($model, 'translate') ? $model->translate($label) : $model->getAttribute($label),
        ], fn ($v) => $v !== null);
    }
}
