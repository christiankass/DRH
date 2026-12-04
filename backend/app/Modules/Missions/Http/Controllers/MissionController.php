<?php

namespace App\Modules\Missions\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Missions\Models\Mission;
use App\Modules\Missions\Models\MissionParticipant;
use App\Modules\Missions\Models\MissionReport;
use App\Modules\Missions\Services\MissionService;
use App\Modules\Workflow\Services\WorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Ordres de mission (M13) : préparation, participants, soumission au circuit de validation,
 * départ, retour, rapport et justification des dépenses, clôture. Les montants des indemnités
 * sont saisis par l'institution : aucun barème n'est imposé par le système.
 */
class MissionController extends CrudController
{
    private const STEPS = ['start' => [['approved'], 'in_progress'], 'complete' => [['in_progress'], 'completed'], 'close' => [['completed'], 'closed']];

    protected function model(): string
    {
        return Mission::class;
    }

    protected function table(): string
    {
        return 'missions';
    }

    protected function viewPermission(): string
    {
        return 'missions.view';
    }

    protected function managePermission(): string
    {
        return 'missions.manage';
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
        $request->validate(['status' => ['nullable', Rule::in(Mission::STATUSES)], 'mission_type' => ['nullable', Rule::in(Mission::TYPES)],
            'employee_id' => ['nullable', 'uuid'], 'q' => ['nullable', 'string', 'max:100'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        return Mission::query()->with(['participants.employee.person', 'department'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('mission_type'), fn ($q, $t) => $q->where('mission_type', $t))
            ->when($request->query('employee_id'), fn ($q, $id) => $q->whereHas('participants', fn ($p) => $p->where('employee_id', $id)))
            ->when($request->query('from'), fn ($q, $d) => $q->where('return_date', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->where('departure_date', '<=', $d))
            ->when($request->query('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('reference_number', 'ilike', "%{$s}%")
                ->orWhere('destination_text', 'ilike', "%{$s}%")->orWhere('purpose', 'ilike', "%{$s}%")))
            ->orderByDesc('departure_date')->orderByDesc('reference_number');
    }

    protected function editable(Model $model): bool
    {
        return $model->status === 'draft';
    }

    protected function inUse(Model $model): bool
    {
        return $model->status !== 'draft';
    }

    protected function rules(?Model $model): array
    {
        $req = $model ? 'sometimes' : 'required';

        return [
            'purpose' => [$req, 'string', 'max:5000'],
            'mission_type' => ['sometimes', Rule::in(Mission::TYPES)],
            'destination_province_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('provinces', 'id')],
            'destination_text' => [$req, 'string', 'max:255'],
            'departure_date' => [$req, 'date'],
            'return_date' => [$req, 'date', ...(request()->filled('departure_date') ? ['after_or_equal:departure_date'] : [])],
            'transport_mode' => ['sometimes', 'nullable', 'string', 'max:30'],
            'funding_source' => ['sometimes', 'nullable', 'string', 'max:150'],
            'budget_line' => ['sometimes', 'nullable', 'string', 'max:60'],
            'requesting_department_id' => ['sometimes', 'nullable', 'uuid', $this->existsInOrg('departments')],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        if (array_key_exists('mission_type', $data) && $data['mission_type'] === null) {
            unset($data['mission_type']);
        }
        if ($model && (isset($data['departure_date']) || isset($data['return_date']))) {
            $from = $data['departure_date'] ?? $model->departure_date->toDateString();
            $to = $data['return_date'] ?? $model->return_date->toDateString();
            if ($to < $from) {
                throw ValidationException::withMessages(['return_date' => __('validation.after_or_equal', ['attribute' => __('validation.attributes.return_date'), 'date' => $from])]);
            }
            app(MissionService::class)->assertAvailable($model->participants()->pluck('employee_id')->all(), $from, $to, $model->id);
        }

        return $model ? $data : $data + ['status' => 'draft', 'requested_by' => $this->tenant()->userId(), 'reference_number' => $this->nextNumber()];
    }

    private function nextNumber(): string
    {
        $prefix = 'OM-'.now()->year.'-';
        $last = Mission::query()->where('reference_number', 'like', $prefix.'%')->orderByDesc('reference_number')->value('reference_number');

        return $prefix.str_pad((string) ($last ? ((int) substr($last, strlen($prefix))) + 1 : 1), 5, '0', STR_PAD_LEFT);
    }

    /** Fiche : gestionnaires, valideurs du circuit en cours, ou participants. */
    public function show(string $id): JsonResponse
    {
        return response()->json(['data' => $this->present($this->findVisible($id))]);
    }

    private function findVisible(string $id): Mission
    {
        /** @var Mission $mission */
        $mission = $this->find($id);
        $own = app(WorkflowService::class)->ownEmployeeId();
        if (! Gate::allows('missions.view') && ! ($own && $mission->participants()->where('employee_id', $own)->exists())
            && ! app(MissionService::class)->canDecide($mission)) {
            throw ApiException::make('forbidden', 403);
        }

        return $mission;
    }

    public function submit(string $id, MissionService $service): JsonResponse
    {
        $this->authorize('missions.manage');
        $mission = $service->submit($this->find($id));
        $this->audit()->log('submit', 'missions', $mission->id);

        return response()->json(['data' => $this->present($mission->fresh())]);
    }

    /** Décision (valider, rejeter, renvoyer) ou étape (départ, retour, clôture). */
    public function action(Request $request, string $id, string $action, MissionService $service): JsonResponse
    {
        return isset(self::STEPS[$action]) ? $this->transition($id, $action) : $this->decide($request, $id, $action, $service);
    }

    private function decide(Request $request, string $id, string $action, MissionService $service): JsonResponse
    {
        $action = ['approve' => 'approve', 'reject' => 'reject', 'send-back' => 'return'][$action];
        $data = $request->validate(['comment' => [$action === 'approve' ? 'nullable' : 'required', 'string', 'max:2000']]);
        $mission = $service->decide($this->find($id), $action, $data['comment'] ?? null);
        $this->audit()->log($action, 'missions', $mission->id, newValues: ['status' => $mission->status]);

        return response()->json(['data' => $this->present($mission)]);
    }

    public function cancel(Request $request, string $id, MissionService $service): JsonResponse
    {
        $this->authorize('missions.manage');
        $data = $request->validate(['comment' => ['nullable', 'string', 'max:2000']]);
        $mission = $service->cancel($this->find($id), $data['comment'] ?? null);
        $this->audit()->log('cancel', 'missions', $mission->id);

        return response()->json(['data' => $this->present($mission->fresh())]);
    }

    /** Départ, retour, clôture. La clôture exige un rapport accepté et des dépenses toutes examinées. */
    private function transition(string $id, string $action): JsonResponse
    {
        $this->authorize('missions.manage');
        /** @var Mission $mission */
        $mission = $this->find($id);
        [$from, $to] = self::STEPS[$action];
        if (! in_array($mission->status, $from, true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        if ($action === 'close') {
            if (! $mission->reports()->whereNotNull('accepted_at')->exists()) {
                throw ApiException::make('mission_report_missing', 409);
            }
            $pending = DB::table('mission_expenses as e')->join('mission_participants as p', 'p.id', '=', 'e.mission_participant_id')
                ->where('p.mission_id', $mission->id)->where('e.status', 'submitted')->exists();
            if ($pending) {
                throw ApiException::make('expenses_pending', 409);
            }
        }
        $mission->update(['status' => $to]);
        $this->audit()->log('update', 'missions', $mission->id, newValues: ['status' => $to]);

        return response()->json(['data' => $this->present($mission->fresh())]);
    }

    /** Portail agent : mes missions. */
    public function mine(): JsonResponse
    {
        $own = $this->ownEmployee();
        $rows = Mission::query()->with(['participants.employee.person', 'department'])
            ->whereHas('participants', fn ($q) => $q->where('employee_id', $own))
            ->whereNotIn('status', ['draft'])->orderByDesc('departure_date')->limit(200)->get();

        return response()->json(['data' => $rows->map(fn ($m) => $this->present($m))->values()]);
    }

    /** Portail agent : dépôt du rapport de mission par un participant. */
    public function reportMine(Request $request, string $id): JsonResponse
    {
        $own = $this->ownEmployee();
        /** @var Mission $mission */
        $mission = $this->find($id);
        if (! $mission->participants()->where('employee_id', $own)->exists()) {
            throw ApiException::make('forbidden', 403);
        }
        if (! in_array($mission->status, ['in_progress', 'completed'], true)) {
            throw ApiException::make('mission_not_started', 409);
        }
        $data = $request->validate(['summary' => ['required', 'string', 'max:20000']]);
        $report = MissionReport::create(['mission_id' => $mission->id, 'submitted_by_employee_id' => $own, 'summary' => $data['summary'], 'submitted_at' => now()]);
        $this->audit()->log('create', 'mission_reports', $report->id);

        return response()->json(['data' => $this->present($mission->fresh())], 201);
    }

    private function ownEmployee(): string
    {
        $own = app(WorkflowService::class)->ownEmployeeId();
        if (! $own) {
            throw ApiException::make('no_employee_record', 403);
        }

        return $own;
    }

    protected function present(Model $m): array
    {
        /** @var Mission $m */
        $m->loadMissing(['participants.employee.person', 'reports.author.person', 'department', 'province']);
        $workflow = app(WorkflowService::class);
        $days = $m->departure_date && $m->return_date ? $m->departure_date->diffInDays($m->return_date) + 1 : null;

        return [
            'id' => $m->id, 'reference_number' => $m->reference_number, 'purpose' => $m->purpose, 'mission_type' => $m->mission_type,
            'destination_province_id' => $m->destination_province_id,
            'destination_province' => self::ref($m->province),
            'destination_text' => $m->destination_text, 'departure_date' => $m->departure_date?->toDateString(),
            'return_date' => $m->return_date?->toDateString(), 'duration_days' => $days, 'transport_mode' => $m->transport_mode,
            'funding_source' => $m->funding_source, 'budget_line' => $m->budget_line,
            'requesting_department_id' => $m->requesting_department_id, 'requesting_department' => self::ref($m->department),
            'status' => $m->status, 'approved_at' => $m->approved_at?->toIso8601String(),
            'participants' => $m->participants->map(fn (MissionParticipant $p) => MissionParticipantController::summarize($p))->values(),
            'participant_names' => $m->participants->map(fn ($p) => $p->employee?->person?->fullName())->filter()->implode(', '),
            'reports' => $m->reports->sortByDesc('submitted_at')->map(fn (MissionReport $r) => [
                'id' => $r->id, 'author' => $r->author?->summary(), 'summary' => $r->summary,
                'submitted_at' => $r->submitted_at?->toIso8601String(), 'accepted_at' => $r->accepted_at?->toIso8601String(),
            ])->values(),
            'workflow' => $workflow->history(MissionService::SUBJECT, $m->id),
            'can_decide' => app(MissionService::class)->canDecide($m),
            'editable' => $this->editable($m),
            'label' => $m->reference_number.' · '.$m->destination_text,
        ];
    }
}
