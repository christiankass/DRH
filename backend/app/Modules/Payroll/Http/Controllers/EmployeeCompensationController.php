<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Payroll\Models\EmployeeCompensation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Avantages et éléments de rémunération individuels (M10) : primes, indemnités, avantages en
 * nature, retenues récurrentes attribués à un agent sur une période, par décision. Ils
 * n'entrent dans la paie qu'après validation par une autre personne que leur auteur.
 */
class EmployeeCompensationController extends CrudController
{
    protected function model(): string
    {
        return EmployeeCompensation::class;
    }

    protected function table(): string
    {
        return 'employee_compensations';
    }

    protected function viewPermission(): string
    {
        return 'benefits.view';
    }

    protected function managePermission(): string
    {
        return 'benefits.manage';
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
        $request->validate(['employee_id' => ['nullable', 'uuid'], 'payroll_component_id' => ['nullable', 'uuid'],
            'status' => ['nullable', Rule::in(EmployeeCompensation::STATUSES)]]);

        return EmployeeCompensation::query()->with(['employee.person', 'component'])
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('payroll_component_id'), fn ($q, $id) => $q->where('payroll_component_id', $id))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByRaw("status = 'pending' DESC")->orderByDesc('start_date');
    }

    protected function editable(Model $model): bool
    {
        return $model->status === 'pending';
    }

    protected function rules(?Model $model): array
    {
        $p = $model ? 'sometimes' : 'required';

        return [
            'employee_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('employees', true)],
            'payroll_component_id' => [$p, 'uuid', $this->existsInOrg('payroll_components')],
            'employment_contract_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('employment_contracts')],
            'amount' => ['sometimes', 'nullable', 'numeric', 'required_without_all:rate,quantity'],
            'rate' => ['sometimes', 'nullable', 'numeric', 'between:-1000,1000'],
            'quantity' => ['sometimes', 'nullable', 'numeric', 'between:0,99999'],
            'currency' => ['sometimes', 'nullable', 'string', 'size:3', Rule::exists('currencies', 'code')],
            'start_date' => [$p, 'date'],
            'end_date' => ['sometimes', 'nullable', 'date', 'after_or_equal:start_date'],
            'source' => ['sometimes', Rule::in(EmployeeCompensation::SOURCES)],
            'decision_reference' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        $employee = $data['employee_id'] ?? $model?->employee_id;
        $component = $data['payroll_component_id'] ?? $model?->payroll_component_id;
        $start = $data['start_date'] ?? $model?->start_date?->toDateString();
        $end = array_key_exists('end_date', $data) ? $data['end_date'] : $model?->end_date?->toDateString();
        $overlap = EmployeeCompensation::query()->where('employee_id', $employee)->where('payroll_component_id', $component)
            ->whereIn('status', ['pending', 'active'])->when($model, fn ($q) => $q->where('id', '<>', $model->getKey()))
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', $start))
            ->when($end, fn ($q) => $q->where('start_date', '<=', $end))->exists();
        if ($overlap) {
            throw ApiException::make('period_overlap', 409);
        }
        $data['currency'] ??= $model?->currency ?? DB::table('organizations')->where('id', $this->tenant()->organizationId())->value('default_currency');

        return $model ? $data : $data + ['status' => 'pending', 'source' => $data['source'] ?? 'decision', 'created_by' => $this->tenant()->userId()];
    }

    public function approve(string $id): JsonResponse
    {
        $this->authorize('benefits.manage');
        $item = $this->find($id);
        if ($item->status !== 'pending') {
            throw ApiException::make('invalid_transition', 409);
        }
        if ($item->created_by === $this->tenant()->userId()) {
            throw ApiException::make('same_requester', 403);
        }
        $item->update(['status' => 'active', 'approved_by' => $this->tenant()->userId(), 'approved_at' => now()]);
        $this->audit()->log('approve', 'employee_compensations', $item->id);

        return response()->json(['data' => $this->present($item->fresh())]);
    }

    /** Fin d'un élément actif à une date (sans effacer l'historique). */
    public function end(Request $request, string $id): JsonResponse
    {
        $this->authorize('benefits.manage');
        $item = $this->find($id);
        $data = $request->validate(['end_date' => ['required', 'date', 'after_or_equal:'.$item->start_date->toDateString()]]);
        if ($item->status !== 'active') {
            throw ApiException::make('invalid_transition', 409);
        }
        try {
            $item->update(['end_date' => $data['end_date'], 'status' => $data['end_date'] < now()->toDateString() ? 'ended' : 'active']);
        } catch (QueryException) {
            throw ApiException::make('period_overlap', 409);
        }
        $this->audit()->log('end', 'employee_compensations', $item->id, newValues: $data);

        return response()->json(['data' => $this->present($item->fresh())]);
    }

    public function cancel(string $id): JsonResponse
    {
        $this->authorize('benefits.manage');
        $item = $this->find($id);
        if ($item->status !== 'pending') {
            throw ApiException::make('invalid_transition', 409);
        }
        $item->update(['status' => 'cancelled']);

        return response()->json(['data' => $this->present($item->fresh())]);
    }

    protected function present(Model $c): array
    {
        /** @var EmployeeCompensation $c */
        return ['id' => $c->id, 'employee_id' => $c->employee_id, 'employee' => $c->employee?->summary(),
            'payroll_component_id' => $c->payroll_component_id, 'payroll_component' => self::ref($c->component),
            'component_type' => $c->component?->component_type, 'employment_contract_id' => $c->employment_contract_id,
            'amount' => $c->amount, 'rate' => $c->rate, 'quantity' => $c->quantity, 'currency' => $c->currency,
            'start_date' => $c->start_date?->toDateString(), 'end_date' => $c->end_date?->toDateString(), 'source' => $c->source,
            'decision_reference' => $c->decision_reference, 'status' => $c->status, 'approved_at' => $c->approved_at?->toIso8601String(),
            'editable' => $c->status === 'pending', 'can_approve' => $c->status === 'pending' && $c->created_by !== $this->tenant()->userId(),
            'label' => ($c->component?->code ?? '').' – '.($c->employee?->person?->fullName() ?? '')];
    }
}
