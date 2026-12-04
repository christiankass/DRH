<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Modules\Core\Http\CrudController;
use App\Modules\Payroll\Models\CurrencyRate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Taux de change retenus par l'institution (D-PAIE-4) : la source est saisie, aucun taux n'est pré-rempli. */
class CurrencyRateController extends CrudController
{
    protected function model(): string
    {
        return CurrencyRate::class;
    }

    protected function table(): string
    {
        return 'currency_rates';
    }

    protected function viewPermission(): string
    {
        return 'payroll.view';
    }

    protected function managePermission(): string
    {
        return 'payroll.configure';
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
        return CurrencyRate::query()->orderByDesc('rate_date')->orderBy('base_currency');
    }

    /** Un taux déjà utilisé par une paie ne change plus : on en saisit un nouveau à une autre date. */
    protected function editable(Model $model): bool
    {
        return ! DB::table('payroll_calculations')->where('currency_rate_id', $model->getKey())->exists();
    }

    protected function rules(?Model $model): array
    {
        $p = $model ? 'sometimes' : 'required';

        return [
            'base_currency' => [$p, 'string', 'size:3', Rule::exists('currencies', 'code')],
            'quote_currency' => [$p, 'string', 'size:3', 'different:base_currency', Rule::exists('currencies', 'code')],
            'rate' => [$p, 'numeric', 'gt:0', 'max:999999999'],
            'rate_date' => [$p, 'date', Rule::unique('currency_rates')->where('organization_id', $this->tenant()->organizationId())
                ->where('base_currency', request('base_currency', $model?->base_currency))->where('quote_currency', request('quote_currency', $model?->quote_currency))
                ->ignore($model?->getKey())],
            'source' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        return $model ? $data : $data + ['created_by' => $this->tenant()->userId()];
    }

    protected function present(Model $r): array
    {
        /** @var CurrencyRate $r */
        return ['id' => $r->id, 'base_currency' => $r->base_currency, 'quote_currency' => $r->quote_currency, 'rate' => $r->rate,
            'rate_date' => $r->rate_date?->toDateString(), 'source' => $r->source,
            'label' => "1 {$r->base_currency} = {$r->rate} {$r->quote_currency} ({$r->rate_date?->toDateString()})"];
    }
}
