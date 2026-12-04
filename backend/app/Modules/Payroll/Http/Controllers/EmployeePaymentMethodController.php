<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Payroll\Models\EmployeePaymentMethod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;

/**
 * Modes de paiement des agents (banque, mobile money, espèces, chèque). Le numéro de compte
 * est chiffré par l'application et n'est jamais renvoyé : seuls ses 4 derniers caractères le
 * sont. Toute modification remet le contrôle anti-fraude à faire (vérification par une autre personne).
 */
class EmployeePaymentMethodController extends CrudController
{
    protected function model(): string
    {
        return EmployeePaymentMethod::class;
    }

    protected function table(): string
    {
        return 'employee_payment_methods';
    }

    protected function viewPermission(): string
    {
        return 'payroll.view';
    }

    protected function managePermission(): string
    {
        return 'payroll.prepare';
    }

    protected function hasCode(): bool
    {
        return false;
    }

    protected function i18nFields(): array
    {
        return [];
    }

    protected function sensitive(): bool
    {
        return true;
    }

    protected function query(Request $request): Builder
    {
        $request->validate(['employee_id' => ['nullable', 'uuid']]);

        return EmployeePaymentMethod::query()->with('employee.person')
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->boolean('unverified'), fn ($q) => $q->whereNull('verified_at'))
            ->orderByRaw('valid_to IS NULL DESC')->orderByDesc('valid_from');
    }

    protected function rules(?Model $model): array
    {
        $p = $model ? 'sometimes' : 'required';

        return [
            'employee_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('employees', true)],
            'method' => [$p, Rule::in(EmployeePaymentMethod::METHODS)],
            'provider_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'account_holder_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'account_number' => ['sometimes', 'nullable', 'string', 'min:4', 'max:64', 'regex:/^[A-Za-z0-9 +\-]+$/'],
            'currency' => ['sometimes', 'nullable', 'string', 'size:3', Rule::exists('currencies', 'code')],
            'valid_from' => ['sometimes', 'date'],
            'valid_to' => ['sometimes', 'nullable', 'date'],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        $method = $data['method'] ?? $model?->method;
        if (array_key_exists('account_number', $data)) {
            $number = preg_replace('/\s+/', '', (string) $data['account_number']);
            unset($data['account_number']);
            if ($number !== '') {
                $data['account_number_encrypted'] = Crypt::encryptString($number);
                $data['account_number_last4'] = substr($number, -4);
                $data['verified_by'] = null;
                $data['verified_at'] = null;
            }
        }
        if (in_array($method, ['bank_transfer', 'mobile_money'], true) && ! ($data['account_number_encrypted'] ?? $model?->account_number_encrypted)) {
            throw ApiException::make('validation_failed', 422, ['account_number' => [__('validation.required', ['attribute' => __('validation.attributes.account_number')])]]);
        }
        if (! $model) {
            // Un nouveau mode par défaut remplace le précédent (clos la veille).
            EmployeePaymentMethod::query()->where('employee_id', $data['employee_id'])->where('is_default', true)->whereNull('valid_to')
                ->update(['valid_to' => now()->subDay()->toDateString(), 'is_default' => false]);
            $data['valid_from'] ??= now()->toDateString();
            $data['is_default'] = true;
        }

        return $data;
    }

    public function verify(string $id): JsonResponse
    {
        $this->authorize('payroll.approve');
        $method = $this->find($id);
        $method->update(['verified_by' => $this->tenant()->userId(), 'verified_at' => now()]);
        $this->audit()->log('verify', 'employee_payment_methods', $method->id);

        return response()->json(['data' => $this->present($method->fresh())]);
    }

    protected function present(Model $m): array
    {
        /** @var EmployeePaymentMethod $m */
        return ['id' => $m->id, 'employee_id' => $m->employee_id, 'employee' => $m->employee?->summary(), 'method' => $m->method,
            'provider_name' => $m->provider_name, 'account_holder_name' => $m->account_holder_name,
            'account_number_masked' => $m->account_number_last4 ? '•••• '.$m->account_number_last4 : null, 'currency' => $m->currency,
            'is_default' => $m->is_default, 'valid_from' => $m->valid_from?->toDateString(), 'valid_to' => $m->valid_to?->toDateString(),
            'verified' => $m->verified_at !== null, 'verified_at' => $m->verified_at?->toIso8601String(),
            'label' => trim($m->method.' '.($m->provider_name ?? '').' '.($m->account_number_last4 ? '•••• '.$m->account_number_last4 : ''))];
    }
}
