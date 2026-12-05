<?php

namespace App\Modules\Exits\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Exits\Models\EmployeeExit;
use App\Modules\Exits\Models\RetirementRecord;
use App\Modules\Exits\Services\ExitService;
use App\Modules\Organization\Services\Settings;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Départs définitifs (M15) : démission, fin de contrat, licenciement, retraite, décès, mutation
 * hors institution. Initié, validé (prise d'effet à la date prévue), soldé (décompte final de
 * paie), archivé. Pour une retraite, un dossier de pension est tenu (base, organisme, années de
 * service calculées). L'âge limite de départ est un paramètre de l'institution, jamais codé.
 */
class EmployeeExitController extends CrudController
{
    private const RETIREMENT_FIELDS = ['retirement_basis', 'pension_file_reference', 'pension_body', 'retirement_notes'];

    protected function model(): string
    {
        return EmployeeExit::class;
    }

    protected function table(): string
    {
        return 'employee_exits';
    }

    protected function viewPermission(): string
    {
        return 'exits.view';
    }

    protected function managePermission(): string
    {
        return 'exits.manage';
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
        $request->validate(['employee_id' => ['nullable', 'uuid'], 'status' => ['nullable', Rule::in(EmployeeExit::STATUSES)],
            'exit_type' => ['nullable', Rule::in(EmployeeExit::TYPES)], 'year' => ['nullable', 'integer', 'min:1900', 'max:2200']]);

        return EmployeeExit::query()->with(['employee.person', 'retirement'])
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('exit_type'), fn ($q, $t) => $q->where('exit_type', $t))
            ->when($request->query('year'), fn ($q, $y) => $q->whereYear('effective_date', $y))
            ->orderByDesc('effective_date');
    }

    protected function editable(Model $model): bool
    {
        return $model->status === 'initiated';
    }

    protected function inUse(Model $model): bool
    {
        return true; // Un départ ne se supprime pas : il s'annule (traçabilité).
    }

    protected function rules(?Model $model): array
    {
        return [
            'employee_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('employees', true)],
            'exit_type' => [$model ? 'sometimes' : 'required', Rule::in(EmployeeExit::TYPES)],
            'notice_date' => ['sometimes', 'nullable', 'date'],
            'effective_date' => [$model ? 'sometimes' : 'required', 'date', ...(request()->filled('notice_date') ? ['after_or_equal:notice_date'] : [])],
            'reason' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'decision_reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'decision_document_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('documents', true)],
            'retirement_basis' => ['sometimes', 'nullable', Rule::in(RetirementRecord::BASES)],
            'pension_file_reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'pension_body' => ['sometimes', 'nullable', 'string', 'max:150'],
            'retirement_notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        $employeeId = $data['employee_id'] ?? $model->employee_id;
        /** @var Employee $employee */
        $employee = Employee::query()->findOrFail($employeeId);
        if (! $model) {
            if ($employee->lifecycle_status === 'exited') {
                throw ApiException::make('employee_already_exited', 409);
            }
            if (EmployeeExit::query()->where('employee_id', $employeeId)->where('status', '<>', 'cancelled')->exists()) {
                throw ApiException::make('exit_exists', 409);
            }
            $data['status'] = 'initiated';
        }
        $effective = $data['effective_date'] ?? $model?->effective_date?->toDateString();
        if ($effective && $employee->hire_date && $effective < $employee->hire_date->toDateString()) {
            throw ApiException::make('date_before_hire', 422);
        }
        $type = $data['exit_type'] ?? $model?->exit_type;
        if ($type === 'retirement' && empty($data['retirement_basis']) && ! $model?->retirement) {
            $data['retirement_basis'] = 'age';
        }

        $this->retirementValues = array_intersect_key($data, array_flip(self::RETIREMENT_FIELDS));

        return array_diff_key($data, array_flip(self::RETIREMENT_FIELDS));
    }

    /** Champs du dossier de pension reçus avec le départ (tables distinctes). */
    private array $retirementValues = [];

    protected function saved(Model $model, array $data, bool $created): void
    {
        /** @var EmployeeExit $model */
        if ($model->exit_type !== 'retirement') {
            $model->retirement()->delete();

            return;
        }
        $values = $this->retirementValues;
        if (($values['retirement_basis'] ?? null) === null) {
            unset($values['retirement_basis']);
        }
        if (array_key_exists('retirement_notes', $values)) {
            $values['notes'] = $values['retirement_notes'];
            unset($values['retirement_notes']);
        }
        $values['service_years'] = app(ExitService::class)->serviceYears($model->employee, $model->effective_date->toDateString());
        $record = $model->retirement()->first();
        $record ? $record->update($values) : RetirementRecord::create($values + ['employee_exit_id' => $model->id,
            'retirement_basis' => $values['retirement_basis'] ?? 'age']);
    }

    /**
     * Validation : le départ prend effet immédiatement si la date est atteinte, sinon à la date
     * prévue. Le gestionnaire qui a initié n'est pas empêché de valider (petites équipes RH).
     */
    public function validateExit(string $id, ExitService $service): JsonResponse
    {
        $this->authorize('exits.manage');
        /** @var EmployeeExit $exit */
        $exit = $this->find($id);
        if ($exit->status !== 'initiated') {
            throw ApiException::make('invalid_transition', 409);
        }
        DB::transaction(function () use ($exit, $service) {
            $exit->update(['status' => 'validated', 'validated_by' => $this->tenant()->userId(), 'validated_at' => now()]);
            $service->applyIfDue($exit->fresh('employee'));
        });
        $this->audit()->log('validate', 'employee_exits', $exit->id, newValues: ['status' => 'validated']);

        return response()->json(['data' => $this->present($exit->fresh())]);
    }

    /** Solde de tout compte : rattachement facultatif à la ligne de paie du décompte final. */
    public function settle(Request $request, string $id): JsonResponse
    {
        $this->authorize('exits.manage');
        /** @var EmployeeExit $exit */
        $exit = $this->find($id);
        if ($exit->status !== 'validated') {
            throw ApiException::make('invalid_transition', 409);
        }
        $data = $request->validate(['final_settlement_run_item_id' => ['nullable', 'uuid',
            Rule::exists('payroll_run_items', 'id')->where('organization_id', $this->tenant()->organizationId())->where('employee_id', $exit->employee_id)]]);
        $exit->update(['status' => 'settled', 'final_settlement_run_item_id' => $data['final_settlement_run_item_id'] ?? null]);
        $this->audit()->log('update', 'employee_exits', $exit->id, newValues: ['status' => 'settled']);

        return response()->json(['data' => $this->present($exit->fresh())]);
    }

    public function archive(string $id): JsonResponse
    {
        $this->authorize('exits.manage');
        /** @var EmployeeExit $exit */
        $exit = $this->find($id);
        if (! in_array($exit->status, ['validated', 'settled'], true) || $exit->employee->lifecycle_status !== 'exited') {
            throw ApiException::make('invalid_transition', 409);
        }
        $exit->update(['status' => 'archived', 'archived_at' => now()]);
        $this->audit()->log('update', 'employee_exits', $exit->id, newValues: ['status' => 'archived']);

        return response()->json(['data' => $this->present($exit->fresh())]);
    }

    /** Annulation possible tant que le départ n'a pas pris effet. */
    public function cancel(string $id, ExitService $service): JsonResponse
    {
        $this->authorize('exits.manage');
        /** @var EmployeeExit $exit */
        $exit = $this->find($id);
        if (! in_array($exit->status, ['initiated', 'validated'], true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        if ($service->isEffective($exit)) {
            throw ApiException::make('exit_already_effective', 409);
        }
        $exit->update(['status' => 'cancelled']);
        $this->audit()->log('cancel', 'employee_exits', $exit->id);

        return response()->json(['data' => $this->present($exit->fresh())]);
    }

    /**
     * Prévisions de départs à la retraite sur un horizon (mois) : premier terme atteint entre l'âge
     * limite (retirement.age_limit) et la durée de carrière maximale (retirement.max_service_years,
     * loi 16/013 art. 80). Sans aucun des deux paramètres, la liste est vide.
     */
    public function forecast(Request $request, Settings $settings): JsonResponse
    {
        $this->authorize('exits.view');
        $data = $request->validate(['months' => ['nullable', 'integer', 'min:1', 'max:240']]);
        $ageLimit = $settings->get('retirement.age_limit');
        $maxYears = $settings->get('retirement.max_service_years');
        $notice = $settings->get('retirement.notice_months');
        $months = (int) ($data['months'] ?? ($notice ?: 12));
        $rows = $ageLimit === null && $maxYears === null ? collect() : DB::table('v_retirement_forecast as f')
            ->where('f.organization_id', $this->tenant()->organizationId())
            ->where('f.projected_retirement_date', '<=', now()->addMonths($months)->toDateString())
            ->orderBy('f.projected_retirement_date')->limit(1000)->get();
        $exits = DB::table('employee_exits')->whereIn('employee_id', $rows->pluck('employee_id'))->where('status', '<>', 'cancelled')
            ->pluck('id', 'employee_id');
        $today = now()->toDateString();
        $noticeLimit = $notice ? now()->addMonths((int) $notice)->toDateString() : null;

        return response()->json(['data' => $rows->map(fn ($r) => [
            'employee_id' => $r->employee_id, 'employee' => ['id' => $r->employee_id, 'employee_number' => $r->employee_number,
                'full_name' => trim($r->last_name.' '.$r->first_name)],
            'birth_date' => $r->birth_date, 'hire_date' => $r->hire_date, 'projected_retirement_date' => $r->projected_retirement_date,
            'retirement_basis' => $r->retirement_basis,
            'overdue' => $r->projected_retirement_date < $today,
            'within_notice' => $noticeLimit !== null && $r->projected_retirement_date <= $noticeLimit,
            'exit_id' => $exits[$r->employee_id] ?? null,
        ])->values(), 'meta' => ['age_limit' => $ageLimit !== null ? (int) $ageLimit : null,
            'max_service_years' => $maxYears !== null ? (int) $maxYears : null, 'notice_months' => $notice !== null ? (int) $notice : null,
            'months' => $months, 'total' => $rows->count()]]);
    }

    protected function present(Model $x): array
    {
        /** @var EmployeeExit $x */
        $x->loadMissing(['employee.person', 'retirement']);
        $r = $x->retirement;
        $employee = $x->employee;

        return [
            'id' => $x->id, 'employee_id' => $x->employee_id, 'employee' => $employee?->summary(), 'exit_type' => $x->exit_type,
            'notice_date' => $x->notice_date?->toDateString(), 'effective_date' => $x->effective_date?->toDateString(),
            'reason' => $x->reason, 'decision_reference' => $x->decision_reference, 'decision_document_id' => $x->decision_document_id,
            'final_settlement_run_item_id' => $x->final_settlement_run_item_id, 'certificate_document_id' => $x->certificate_document_id,
            'status' => $x->status, 'validated_at' => $x->validated_at?->toIso8601String(), 'archived_at' => $x->archived_at?->toIso8601String(),
            'is_effective' => $employee?->lifecycle_status === 'exited',
            'hire_date' => $employee?->hire_date?->toDateString(),
            'retirement' => $r ? ['retirement_basis' => $r->retirement_basis, 'pension_file_reference' => $r->pension_file_reference,
                'pension_body' => $r->pension_body, 'service_years' => $r->service_years, 'notes' => $r->notes] : null,
            'retirement_basis' => $r?->retirement_basis, 'pension_file_reference' => $r?->pension_file_reference,
            'pension_body' => $r?->pension_body, 'service_years' => $r?->service_years, 'retirement_notes' => $r?->notes,
            'editable' => $this->editable($x),
            'label' => ($employee?->person?->fullName() ?? '').' · '.$x->effective_date?->toDateString(),
        ];
    }
}
