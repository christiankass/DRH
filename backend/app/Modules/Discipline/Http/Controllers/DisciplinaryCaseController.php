<?php

namespace App\Modules\Discipline\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Discipline\Models\DisciplinaryCase;
use App\Modules\Discipline\Models\DisciplinaryDecision;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Dossiers disciplinaires (données sensibles : chaque consultation est journalisée) : ouverture,
 * audition de l'agent, délibération, décision, recours, clôture. Une procédure ne peut aboutir
 * à une sanction sans que l'agent ait été entendu (date d'audition et moyens de défense).
 */
class DisciplinaryCaseController extends CrudController
{
    private const TRANSITIONS = ['deliberate' => [['hearing'], 'deliberation'], 'appeal' => [['decided'], 'appealed'],
        'close' => [['decided', 'appealed'], 'closed'], 'dismiss' => [['open', 'hearing', 'deliberation'], 'dismissed']];

    protected function model(): string
    {
        return DisciplinaryCase::class;
    }

    protected function table(): string
    {
        return 'disciplinary_cases';
    }

    protected function viewPermission(): string
    {
        return 'discipline.view';
    }

    protected function managePermission(): string
    {
        return 'discipline.manage';
    }

    protected function sensitive(): bool
    {
        return true;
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
        $request->validate(['employee_id' => ['nullable', 'uuid'], 'status' => ['nullable', Rule::in(DisciplinaryCase::STATUSES)],
            'case_type' => ['nullable', Rule::in(DisciplinaryCase::TYPES)]]);

        return DisciplinaryCase::query()->with(['employee.person'])
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('case_type'), fn ($q, $t) => $q->where('case_type', $t))
            ->orderByDesc('opened_at')->orderByDesc('case_number');
    }

    protected function editable(Model $model): bool
    {
        return in_array($model->status, ['open', 'hearing', 'deliberation'], true);
    }

    protected function inUse(Model $model): bool
    {
        return true; // Un dossier disciplinaire ne se supprime pas : il se classe sans suite.
    }

    protected function rules(?Model $model): array
    {
        return [
            'employee_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('employees', true)],
            'case_type' => [$model ? 'sometimes' : 'required', Rule::in(DisciplinaryCase::TYPES)],
            'facts' => [$model ? 'sometimes' : 'required', 'string', 'max:10000'],
            'facts_date' => ['sometimes', 'nullable', 'date', 'before_or_equal:today'],
            'opened_at' => ['sometimes', 'nullable', 'date', 'before_or_equal:today'],
            'employee_defense' => ['sometimes', 'nullable', 'string', 'max:10000'],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        if (array_key_exists('opened_at', $data) && $data['opened_at'] === null) {
            unset($data['opened_at']);
        }

        return $model ? $data : $data + ['status' => 'open', 'reported_by' => $this->tenant()->userId(), 'case_number' => $this->nextNumber()];
    }

    private function nextNumber(): string
    {
        $prefix = 'DISC-'.now()->year.'-';
        $last = DisciplinaryCase::query()->where('case_number', 'like', $prefix.'%')->orderByDesc('case_number')->value('case_number');

        return $prefix.str_pad((string) ($last ? ((int) substr($last, strlen($prefix))) + 1 : 1), 5, '0', STR_PAD_LEFT);
    }

    /** Convocation : date d'audition de l'agent. */
    public function hearing(Request $request, string $id): JsonResponse
    {
        $this->authorize('discipline.manage');
        $case = $this->find($id);
        $data = $request->validate(['hearing_date' => ['required', 'date']]);
        if (! in_array($case->status, ['open', 'hearing'], true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        $case->update(['status' => 'hearing', 'hearing_date' => $data['hearing_date']]);
        $this->audit()->log('update', 'disciplinary_cases', $case->id, sensitive: true, newValues: ['status' => 'hearing']);

        return response()->json(['data' => $this->present($case->fresh())]);
    }

    public function transition(Request $request, string $id, string $action): JsonResponse
    {
        $this->authorize('discipline.manage');
        $case = $this->find($id);
        [$from, $to] = self::TRANSITIONS[$action];
        if (! in_array($case->status, $from, true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        $data = $request->validate(['employee_defense' => ['nullable', 'string', 'max:10000'], 'closed_at' => ['nullable', 'date']]);
        $case->update(['status' => $to]
            + ($action === 'deliberate' && ! empty($data['employee_defense']) ? ['employee_defense' => $data['employee_defense']] : [])
            + (in_array($to, ['closed', 'dismissed'], true) ? ['closed_at' => $data['closed_at'] ?? now()->toDateString()] : []));
        $this->audit()->log('update', 'disciplinary_cases', $case->id, sensitive: true, newValues: ['status' => $to]);

        return response()->json(['data' => $this->present($case->fresh())]);
    }

    /** Décision (sanction) : le type de sanction vient de la liste paramétrée par l'institution. */
    public function decide(Request $request, string $id): JsonResponse
    {
        $this->authorize('discipline.manage');
        /** @var DisciplinaryCase $case */
        $case = $this->find($id);
        $data = $request->validate([
            'sanction_type_id' => ['required', 'uuid', Rule::exists('reference_values', 'id')->where('domain', 'sanction_type')
                ->where('organization_id', $this->tenant()->organizationId())],
            'decision_reference' => ['required', 'string', 'max:100'],
            'decision_date' => ['required', 'date', 'before_or_equal:today'],
            'authority' => ['required', 'string', 'max:150'],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'payroll_impact' => ['boolean'],
        ]);
        $allowed = $case->case_type === 'procedure' ? ['deliberation'] : ['open', 'hearing', 'deliberation', 'appealed'];
        if ($case->case_type === 'procedure' && $case->status === 'appealed') {
            $allowed[] = 'appealed';
        }
        if (! in_array($case->status, $allowed, true)) {
            throw ApiException::make($case->case_type === 'procedure' && in_array($case->status, ['open', 'hearing'], true) ? 'hearing_required' : 'invalid_transition', 409);
        }
        if ($case->case_type === 'procedure' && ! $case->hearing_date) {
            throw ApiException::make('hearing_required', 409);
        }
        $decision = DB::transaction(function () use ($case, $data) {
            $decision = DisciplinaryDecision::create(['disciplinary_case_id' => $case->id, 'created_by' => $this->tenant()->userId()] + $data);
            $case->update(['status' => 'decided']);

            return $decision;
        });
        $this->audit()->log('approve', 'disciplinary_decisions', $decision->id, sensitive: true, newValues: ['case' => $case->case_number]);

        return response()->json(['data' => $this->present($case->fresh())], 201);
    }

    protected function present(Model $c): array
    {
        /** @var DisciplinaryCase $c */
        $decisions = $c->decisions()->with('sanctionType')->orderBy('decision_date')->get();

        return ['id' => $c->id, 'case_number' => $c->case_number, 'employee_id' => $c->employee_id, 'employee' => $c->employee?->summary(),
            'case_type' => $c->case_type, 'facts' => $c->facts, 'facts_date' => $c->facts_date?->toDateString(), 'opened_at' => $c->opened_at?->toDateString(),
            'status' => $c->status, 'hearing_date' => $c->hearing_date?->toDateString(), 'employee_defense' => $c->employee_defense,
            'closed_at' => $c->closed_at?->toDateString(), 'editable' => $this->editable($c),
            'decisions' => $decisions->map(fn ($d) => ['id' => $d->id, 'sanction_type' => $d->sanctionType ? ['id' => $d->sanctionType->id, 'code' => $d->sanctionType->code,
                'name_display' => $d->sanctionType->translate('label')] : null, 'decision_reference' => $d->decision_reference,
                'decision_date' => $d->decision_date?->toDateString(), 'authority' => $d->authority, 'effective_from' => $d->effective_from?->toDateString(),
                'effective_to' => $d->effective_to?->toDateString(), 'payroll_impact' => $d->payroll_impact])->values(),
            'sanction' => $decisions->last()?->sanctionType?->translate('label')];
    }
}
