<?php

namespace App\Modules\Personnel\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Personnel\Models\DocumentType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Types de pièces : nationaux (lecture seule ici) et propres à l'institution. */
class DocumentTypeController extends CrudController
{
    protected function model(): string
    {
        return DocumentType::class;
    }

    protected function table(): string
    {
        return 'document_types';
    }

    protected function viewPermission(): string
    {
        return 'documents.view';
    }

    protected function managePermission(): string
    {
        return 'documents.manage';
    }

    protected function codeMax(): int
    {
        return 50;
    }

    protected function query(Request $request): Builder
    {
        $request->validate(['category' => ['nullable', Rule::in(DocumentType::CATEGORIES)]]);

        return DocumentType::query()
            ->when($request->query('category'), fn ($q, $c) => $q->where('category', $c))
            ->orderBy('category')->orderBy('code');
    }

    protected function editable(Model $model): bool
    {
        // Les types nationaux relèvent de l'administration nationale.
        return ! $model->isNational();
    }

    protected function rules(?Model $model): array
    {
        return [
            'category' => [$model ? 'sometimes' : 'required', Rule::in(DocumentType::CATEGORIES)],
            'is_required_for_employee' => ['sometimes', 'boolean'],
            'has_expiry' => ['sometimes', 'boolean'],
            'confidentiality' => ['sometimes', Rule::in(DocumentType::CONFIDENTIALITY)],
            'retention_years' => ['sometimes', 'nullable', 'integer', 'between:1,200'],
        ];
    }

    protected function inUse(Model $model): bool
    {
        return DB::table('documents')->where('document_type_id', $model->getKey())->exists();
    }

    protected function prepare(array $data, ?Model $model): array
    {
        if ($model === null && DocumentType::query()->whereNull('organization_id')->where('code', $data['code'])->exists()) {
            throw ApiException::make('duplicate_code', 409);
        }

        return $data;
    }

    protected function present(Model $type): array
    {
        /** @var DocumentType $type */
        return [
            'id' => $type->id,
            'code' => $type->code,
            'name' => $type->name,
            'name_display' => $type->translate('name'),
            'category' => $type->category,
            'is_required_for_employee' => $type->is_required_for_employee,
            'has_expiry' => $type->has_expiry,
            'confidentiality' => $type->confidentiality,
            'retention_years' => $type->retention_years,
            'is_national' => $type->isNational(),
        ];
    }
}
