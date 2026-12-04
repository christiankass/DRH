<?php

namespace App\Modules\Training\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Core\Http\I18nRules;
use App\Modules\Training\Models\Competency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Référentiel des compétences : national (lecture seule ici) et propre à l'institution. */
class CompetencyController extends CrudController
{
    protected function model(): string
    {
        return Competency::class;
    }

    protected function table(): string
    {
        return 'competencies';
    }

    protected function viewPermission(): string
    {
        return 'training.view';
    }

    protected function managePermission(): string
    {
        return 'training.manage';
    }

    protected function codeMax(): int
    {
        return 50;
    }

    protected function optionalI18nFields(): array
    {
        return ['description'];
    }

    protected function query(Request $request): Builder
    {
        $request->validate(['domain_code' => ['nullable', 'string', 'max:50']]);

        return Competency::query()->when($request->query('domain_code'), fn ($q, $d) => $q->where('domain_code', $d))
            ->orderBy('domain_code')->orderBy('code');
    }

    protected function editable(Model $model): bool
    {
        return ! $model->isNational();
    }

    protected function inUse(Model $model): bool
    {
        return DB::table('employee_competencies')->where('competency_id', $model->getKey())->exists()
            || DB::table('training_program_competencies')->where('competency_id', $model->getKey())->exists();
    }

    protected function rules(?Model $model): array
    {
        return I18nRules::for('description', required: false, max: 2000, sometimes: true)
            + ['domain_code' => ['sometimes', 'nullable', 'string', 'max:50']];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        if ($model === null && Competency::query()->whereNull('organization_id')->where('code', $data['code'])->exists()) {
            throw ApiException::make('duplicate_code', 409);
        }

        return $data;
    }

    protected function present(Model $c): array
    {
        /** @var Competency $c */
        return ['id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'name_display' => $c->translate('name'),
            'description' => $c->description, 'description_display' => $c->description ? $c->translate('description') : null,
            'domain_code' => $c->domain_code, 'is_national' => $c->isNational()];
    }
}
