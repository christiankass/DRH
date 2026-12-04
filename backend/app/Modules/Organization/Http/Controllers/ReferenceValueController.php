<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Organization\Models\ReferenceValue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Listes de valeurs bilingues (M01 Paramètres) : situations administratives, pièces d'identité,
 * types de sanction... Lecture par tout compte de l'institution (listes de choix), gestion avec
 * settings.manage. Les valeurs nationales ne sont pas modifiables ici.
 */
class ReferenceValueController extends CrudController
{
    protected function model(): string
    {
        return ReferenceValue::class;
    }

    protected function table(): string
    {
        return 'reference_values';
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
        return 50;
    }

    protected function i18nFields(): array
    {
        return ['label'];
    }

    protected function codeScope(): array
    {
        return ['domain' => request()->input('domain', request()->route('id') ? ReferenceValue::query()->find(request()->route('id'))?->domain : null)];
    }

    /** Listes de choix : lisibles par tout compte connecté à l'institution. */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['domain' => ['nullable', 'string', 'max:50']]);
        $page = $this->query($request)->paginate(min(max((int) $request->query('per_page', 200), 1), 500));

        return response()->json([
            'data' => $page->getCollection()->map(fn ($m) => $this->present($m))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json(['data' => $this->present($this->find($id))]);
    }

    protected function query(Request $request): Builder
    {
        return ReferenceValue::query()
            ->when($request->query('domain'), fn ($q, $d) => $q->where('domain', $d))
            ->when(! Gate::allows('settings.manage') || $request->boolean('active_only'), fn ($q) => $q->where('is_active', true))
            ->orderBy('domain')->orderBy('sort_order')->orderBy('code');
    }

    protected function editable(Model $model): bool
    {
        return ! $model->isNational();
    }

    protected function rules(?Model $model): array
    {
        return [
            'domain' => [$model ? 'prohibited' : 'required', 'string', 'max:50', 'regex:/^[a-z][a-z0-9_]*$/'],
            'sort_order' => ['sometimes', 'integer', 'between:0,32767'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        if ($model === null && ReferenceValue::query()->whereNull('organization_id')
            ->where('domain', $data['domain'])->where('code', $data['code'])->exists()) {
            throw ApiException::make('duplicate_code', 409);
        }

        return $data;
    }

    protected function present(Model $value): array
    {
        /** @var ReferenceValue $value */
        return [
            'id' => $value->id,
            'domain' => $value->domain,
            'code' => $value->code,
            'label' => $value->label,
            'label_display' => $value->translate('label'),
            'name_display' => $value->translate('label'),
            'sort_order' => $value->sort_order,
            'is_active' => $value->is_active,
            'is_national' => $value->isNational(),
        ];
    }
}
