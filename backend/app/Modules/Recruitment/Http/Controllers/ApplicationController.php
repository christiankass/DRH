<?php

namespace App\Modules\Recruitment\Http\Controllers;

use App\Modules\Career\Models\EmploymentContract;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Personnel\Services\EmployeeService;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\RecruitmentNeed;
use App\Modules\Recruitment\Models\RecruitmentOffer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Candidatures (étapes 4 à 8) : réception, présélection, tests et entretiens, classement,
 * décision puis engagement, qui crée le dossier agent à partir de l'identité du candidat
 * (sans ressaisie) et, au besoin, un contrat en brouillon.
 */
class ApplicationController extends CrudController
{
    private const OPEN = ['received', 'shortlisted', 'tested', 'interviewed', 'ranked', 'selected'];

    protected function model(): string
    {
        return Application::class;
    }

    protected function table(): string
    {
        return 'applications';
    }

    protected function viewPermission(): string
    {
        return 'recruitment.view';
    }

    protected function managePermission(): string
    {
        return 'recruitment.manage';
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
        $request->validate(['recruitment_offer_id' => ['nullable', 'uuid'], 'candidate_id' => ['nullable', 'uuid'], 'status' => ['nullable', Rule::in(Application::STATUSES)]]);

        return Application::query()->with(['offer', 'candidate.person'])
            ->when($request->query('recruitment_offer_id'), fn ($q, $id) => $q->where('recruitment_offer_id', $id))
            ->when($request->query('candidate_id'), fn ($q, $id) => $q->where('candidate_id', $id))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByRaw('final_rank NULLS LAST')->orderByDesc('total_score')->orderBy('submitted_at');
    }

    protected function editable(Model $model): bool
    {
        return $model->status === 'received';
    }

    protected function rules(?Model $model): array
    {
        return [
            'recruitment_offer_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('recruitment_offers')],
            'candidate_id' => [$model ? 'prohibited' : 'required', 'uuid', $this->existsInOrg('candidates'),
                Rule::unique('applications', 'candidate_id')->where('recruitment_offer_id', request('recruitment_offer_id'))],
            'submitted_at' => ['sometimes', 'nullable', 'date', 'before_or_equal:now'],
        ];
    }

    protected function prepare(array $data, ?Model $model): array
    {
        if (! $model && RecruitmentOffer::query()->whereKey($data['recruitment_offer_id'])->value('status') !== 'published') {
            throw ApiException::make('offer_not_open', 409);
        }

        if (array_key_exists('submitted_at', $data) && $data['submitted_at'] === null) {
            unset($data['submitted_at']);
        }

        return $model ? $data : $data + ['status' => 'received'];
    }

    public function shortlist(string $id): JsonResponse
    {
        return $this->move($id, ['received'], 'shortlisted');
    }

    public function select(string $id): JsonResponse
    {
        return $this->move($id, ['shortlisted', 'tested', 'interviewed', 'ranked'], 'selected');
    }

    public function reject(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['comment' => ['required', 'string', 'max:2000']]);

        return $this->move($id, array_diff(self::OPEN, ['selected']), 'rejected', $data['comment']);
    }

    public function withdraw(string $id): JsonResponse
    {
        return $this->move($id, self::OPEN, 'withdrawn');
    }

    private function move(string $id, array $from, string $to, ?string $comment = null): JsonResponse
    {
        $this->authorize('recruitment.manage');
        $application = $this->find($id);
        if (! in_array($application->status, $from, true)) {
            throw ApiException::make('invalid_transition', 409);
        }
        $application->update(['status' => $to, 'decision_by' => $this->tenant()->userId(), 'decision_at' => now()]);
        $this->audit()->log(match ($to) {
            'rejected' => 'reject', 'selected' => 'approve', default => 'update'
        }, 'applications', $application->id,
            newValues: array_filter(['status' => $to, 'comment' => $comment]));

        return response()->json(['data' => $this->present($application->fresh())]);
    }

    /**
     * Engagement d'un candidat retenu : dossier agent (identité reprise du candidat), coordonnées,
     * affectation, grade et, au besoin, contrat en brouillon (soumis ensuite à validation, M05).
     */
    public function hire(Request $request, string $id, EmployeeService $service): JsonResponse
    {
        $this->authorize('recruitment.manage');
        $this->authorize('employees.manage');
        /** @var Application $application */
        $application = $this->find($id);
        if ($application->status !== 'selected') {
            throw ApiException::make('invalid_transition', 409);
        }
        $offer = $application->offer;
        $data = $request->validate([
            'hire_date' => ['required', 'date'],
            'department_id' => ['nullable', 'uuid', $this->existsInOrg('departments')],
            'position_id' => ['nullable', 'uuid', $this->existsInOrg('positions', true)],
            'site_id' => ['nullable', 'uuid', $this->existsInOrg('sites')],
            'job_grade_id' => ['nullable', 'uuid', $this->existsInOrg('job_grades')],
            'employee_number' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9_.\-\/]+$/',
                Rule::unique('employees', 'employee_number')->where('organization_id', $this->tenant()->organizationId())],
            'create_contract' => ['boolean'],
            'contract_type_id' => ['nullable', 'uuid', $this->existsInOrg('contract_types')],
            'contract_end_date' => ['nullable', 'date', 'after:hire_date'],
            'probation_end_date' => ['nullable', 'date', 'after_or_equal:hire_date'],
        ]);
        $data['contract_type_id'] ??= $offer->contract_type_id;
        if (($data['create_contract'] ?? false) && ! $data['contract_type_id']) {
            throw ValidationException::withMessages(['contract_type_id' => __('validation.required', ['attribute' => __('validation.attributes.contract_type_id')])]);
        }
        $data['position_id'] ??= $offer->position_id;
        $data['site_id'] ??= $offer->site_id;
        $data['department_id'] ??= $offer->need?->department_id ?? $offer->position?->department_id;

        $employee = DB::transaction(function () use ($application, $offer, $data, $service) {
            // Verrou sur l'offre : pas plus d'engagements que de postes ouverts.
            RecruitmentOffer::query()->whereKey($offer->id)->lockForUpdate()->first();
            if (Application::query()->where('recruitment_offer_id', $offer->id)->where('status', 'hired')->count() >= $offer->openings) {
                throw ApiException::make('openings_filled', 409);
            }
            $candidate = $application->candidate;
            $employee = $service->hire(['person_id' => $candidate->person_id, 'email' => $candidate->email, 'phone' => $candidate->phone,
                'status_reason' => 'Recrutement '.$offer->reference_number] + array_filter($data, fn ($v) => $v !== null));
            if ($data['create_contract'] ?? false) {
                EmploymentContract::create(['employee_id' => $employee->id, 'contract_type_id' => $data['contract_type_id'],
                    'reference_number' => 'ENG-'.$employee->employee_number, 'start_date' => $data['hire_date'],
                    'end_date' => $data['contract_end_date'] ?? null, 'probation_end_date' => $data['probation_end_date'] ?? null,
                    'position_id' => $data['position_id'], 'job_grade_id' => $data['job_grade_id'] ?? null,
                    'status' => 'draft', 'created_by' => $this->tenant()->userId()]);
            }
            $application->update(['status' => 'hired', 'hired_employee_id' => $employee->id, 'decision_by' => $this->tenant()->userId(), 'decision_at' => now()]);

            // Offre achevée et besoin pourvu une fois tous les postes occupés.
            if (Application::query()->where('recruitment_offer_id', $offer->id)->where('status', 'hired')->count() >= $offer->openings) {
                $offer->update(['status' => 'completed']);
                if ($offer->recruitment_need_id) {
                    RecruitmentNeed::query()->whereKey($offer->recruitment_need_id)->update(['status' => 'filled']);
                }
            }

            return $employee;
        });
        $this->audit()->log('create', 'employees', $employee->id, newValues: ['application_id' => $application->id]);

        return response()->json(['data' => $this->present($application->fresh())]);
    }

    /** Données de la fiche d'engagement imprimable. */
    public function engagement(string $id): JsonResponse
    {
        $this->authorize('recruitment.view');
        /** @var Application $application */
        $application = $this->find($id);
        if ($application->status !== 'hired') {
            throw ApiException::make('invalid_transition', 409);
        }
        $employee = DB::table('employees')->where('id', $application->hired_employee_id)->first();
        $assignment = DB::table('employee_assignments as a')->leftJoin('departments as d', 'd.id', '=', 'a.department_id')
            ->leftJoin('positions as p', 'p.id', '=', 'a.position_id')->where('a.employee_id', $employee->id)->where('a.is_primary', true)
            ->select('d.name as department', 'p.title as position')->first();
        $contract = DB::table('employment_contracts as c')->join('contract_types as t', 't.id', '=', 'c.contract_type_id')
            ->where('c.employee_id', $employee->id)->orderByDesc('c.created_at')
            ->select('c.reference_number', 'c.start_date', 'c.end_date', 'c.status', 't.name as type')->first();
        $organization = DB::table('organizations')->where('id', $this->tenant()->organizationId())->first(['code', 'name']);
        $i18n = fn ($v) => $v ? json_decode($v, true) : null;

        return response()->json(['data' => [
            'application' => $this->present($application),
            'organization' => ['code' => $organization->code, 'name' => $i18n($organization->name)],
            'employee' => ['id' => $employee->id, 'employee_number' => $employee->employee_number, 'hire_date' => $employee->hire_date,
                'lifecycle_status' => $employee->lifecycle_status],
            'assignment' => $assignment ? ['department' => $i18n($assignment->department), 'position' => $i18n($assignment->position)] : null,
            'contract' => $contract ? ['reference_number' => $contract->reference_number, 'start_date' => $contract->start_date,
                'end_date' => $contract->end_date, 'status' => $contract->status, 'type' => $i18n($contract->type)] : null,
        ]]);
    }

    protected function present(Model $a): array
    {
        /** @var Application $a */
        $c = $a->candidate;
        $p = $c?->person;

        return ['id' => $a->id, 'recruitment_offer_id' => $a->recruitment_offer_id,
            'offer' => $a->offer ? ['id' => $a->offer->id, 'reference_number' => $a->offer->reference_number, 'title_display' => $a->offer->translate('title')] : null,
            'candidate_id' => $a->candidate_id, 'candidate' => $c ? ['id' => $c->id, 'full_name' => trim(implode(' ', array_filter([$p?->last_name, $p?->middle_name, $p?->first_name]))),
                'email' => $c->email, 'phone' => $c->phone, 'highest_degree' => $c->highest_degree,
                'years_of_experience' => $c->years_of_experience !== null ? (float) $c->years_of_experience : null] : null,
            'submitted_at' => $a->submitted_at?->toIso8601String(), 'status' => $a->status,
            'total_score' => $a->total_score !== null ? (float) $a->total_score : null, 'final_rank' => $a->final_rank,
            'decision_at' => $a->decision_at?->toIso8601String(), 'hired_employee_id' => $a->hired_employee_id,
            'editable' => $a->status === 'received',
            'label' => ($a->offer?->reference_number ?? '').' · '.trim(implode(' ', array_filter([$p?->last_name, $p?->first_name])))];
    }
}
