<?php

namespace App\Modules\Personnel\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Personnel\Models\Employee;
use App\Modules\Personnel\Models\EmployeeContact;
use App\Modules\Personnel\Services\EmployeeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * M03 Dossiers agents : annuaire, fiche complète, engagement, mise à jour, changements de statut.
 * Les données personnelles sensibles (naissance, pièce d'identité, situation matrimoniale) ne sont
 * renvoyées qu'avec employees.view_sensitive, et leur consultation est journalisée (RG010).
 */
class EmployeeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('employees.view');
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(Employee::STATUSES)],
            'department_id' => ['nullable', 'uuid'],
            'site_id' => ['nullable', 'uuid'],
            'job_category_id' => ['nullable', 'uuid'],
            'contract_type_id' => ['nullable', 'uuid'],
            'sex' => ['nullable', Rule::in(['M', 'F'])],
        ]);
        $locale = app()->getLocale();
        $query = DB::table('v_employee_directory as d')
            ->where('d.organization_id', $this->tenant()->organizationId())
            ->leftJoin('job_grades as g', 'g.id', '=', 'd.job_grade_id')
            ->select('d.*', 'g.code as grade_code', 'g.name as grade_name')
            ->when($request->query('q'), function ($q, $term) {
                $like = '%'.mb_strtolower($term).'%';
                $q->where(fn ($w) => $w->whereRaw('lower(d.last_name) like ?', [$like])
                    ->orWhereRaw('lower(d.first_name) like ?', [$like])
                    ->orWhereRaw('lower(d.middle_name) like ?', [$like])
                    ->orWhereRaw('lower(d.employee_number) like ?', [$like])
                    ->orWhereRaw('lower(d.administrative_number) like ?', [$like]));
            })
            ->when($request->query('status'), fn ($q, $s) => $q->where('d.lifecycle_status', $s), fn ($q) => $q->where('d.lifecycle_status', '<>', 'exited'))
            ->when($request->query('department_id'), fn ($q, $id) => $q->where('d.department_id', $id))
            ->when($request->query('site_id'), fn ($q, $id) => $q->where('d.site_id', $id))
            ->when($request->query('job_category_id'), fn ($q, $id) => $q->where('d.job_category_id', $id))
            ->when($request->query('contract_type_id'), fn ($q, $id) => $q->where('d.contract_type_id', $id))
            ->when($request->query('sex'), fn ($q, $s) => $q->where('d.sex', $s))
            ->orderBy('d.last_name')->orderBy('d.first_name');

        $perPage = min(max((int) $request->query('per_page', 50), 1), 500);
        $page = $query->paginate($perPage);

        return response()->json([
            'data' => $page->getCollection()->map(fn ($row) => [
                'id' => $row->employee_id,
                'employee_number' => $row->employee_number,
                'administrative_number' => $row->administrative_number,
                'full_name' => self::fullName($row->last_name, $row->middle_name, $row->first_name),
                'sex' => $row->sex,
                'hire_date' => $row->hire_date,
                'lifecycle_status' => $row->lifecycle_status,
                'department' => $row->department_id ? ['id' => $row->department_id, 'name_display' => $locale === 'en' ? $row->department_name_en : $row->department_name_fr] : null,
                'position' => $row->position_id ? ['id' => $row->position_id, 'name_display' => $locale === 'en' ? $row->position_title_en : $row->position_title_fr] : null,
                'job_grade' => $row->job_grade_id ? ['id' => $row->job_grade_id, 'code' => $row->grade_code, 'name_display' => I18nText::resolve(json_decode($row->grade_name, true))] : null,
                'grade_step' => $row->grade_step,
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $this->authorize('employees.view');
        $employee = $this->find($id);
        $sensitive = Gate::allows('employees.view_sensitive');
        if ($sensitive) {
            $this->audit()->log('view', 'employees', $employee->id, sensitive: true);
        }

        return response()->json(['data' => $this->present($employee, $sensitive, detailed: true)]);
    }

    /** Recherche légère pour les listes de choix (supérieur, participants...). */
    public function lookup(Request $request): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        abort_unless(Gate::any(['employees.view', 'attendance.manage', 'leave.manage', 'missions.manage', 'training.manage',
            'payroll.prepare', 'contracts.manage', 'careers.manage', 'performance.manage', 'discipline.manage', 'exits.manage', 'recruitment.manage', 'benefits.manage']), 403);
        $rows = DB::table('employees as e')->join('people as p', 'p.id', '=', 'e.person_id')
            ->where('e.organization_id', $this->tenant()->organizationId())->whereNull('e.deleted_at')
            ->where('e.lifecycle_status', '<>', 'exited')
            ->when($request->query('q'), function ($q, $term) {
                $like = '%'.mb_strtolower($term).'%';
                $q->where(fn ($w) => $w->whereRaw('lower(p.last_name) like ?', [$like])->orWhereRaw('lower(p.first_name) like ?', [$like])
                    ->orWhereRaw('lower(e.employee_number) like ?', [$like]));
            })
            ->orderBy('p.last_name')->orderBy('p.first_name')->limit(1000)
            ->get(['e.id', 'e.employee_number', 'p.last_name', 'p.middle_name', 'p.first_name']);

        return response()->json(['data' => $rows->map(fn ($r) => [
            'id' => $r->id, 'employee_number' => $r->employee_number, 'full_name' => self::fullName($r->last_name, $r->middle_name, $r->first_name),
        ])]);
    }

    public function store(Request $request, EmployeeService $service): JsonResponse
    {
        $this->authorize('employees.manage');
        $data = $request->validate($this->rules(null));
        $employee = $service->hire($data);
        $this->audit()->log('create', 'employees', $employee->id);

        return response()->json(['data' => $this->present($employee->fresh(), Gate::allows('employees.view_sensitive'), detailed: true)], 201);
    }

    public function update(Request $request, string $id, EmployeeService $service): JsonResponse
    {
        $this->authorize('employees.manage');
        $employee = $this->find($id);
        $data = $request->validate($this->rules($employee));
        // Sans habilitation aux données sensibles, ces champs ne peuvent pas être modifiés.
        if (! Gate::allows('employees.view_sensitive')) {
            $data = array_diff_key($data, array_flip(['birth_date', 'birth_place', 'nationality_code', 'id_document_type_code', 'id_document_number', 'marital_status_code']));
        }
        $service->update($employee, $data);

        return response()->json(['data' => $this->present($employee->fresh(), Gate::allows('employees.view_sensitive'), detailed: true)]);
    }

    /** Changement de statut (suspension, réintégration...) ou de situation administrative. */
    public function changeStatus(Request $request, string $id, EmployeeService $service): JsonResponse
    {
        $this->authorize('employees.manage');
        $employee = $this->find($id);
        $data = $request->validate([
            'lifecycle_status' => ['required', Rule::in(['pre_hire', 'active', 'suspended'])],
            'effective_date' => ['required', 'date'],
            'administrative_situation_id' => ['nullable', 'uuid', $this->referenceRule('administrative_situation')],
            'reason' => ['nullable', 'string', 'max:2000'],
            'decision_reference' => ['nullable', 'string', 'max:100'],
        ]);
        if ($employee->lifecycle_status === 'exited') {
            throw ApiException::make('employee_exited', 409);
        }
        $service->changeStatus($employee, $data['lifecycle_status'], $data['effective_date'], $data['administrative_situation_id'] ?? null,
            $data['reason'] ?? null, $data['decision_reference'] ?? null);
        $this->audit()->log('update', 'employees', $employee->id, newValues: ['lifecycle_status' => $data['lifecycle_status']]);

        return response()->json(['data' => $this->present($employee->fresh(), Gate::allows('employees.view_sensitive'), detailed: true)]);
    }

    /** Rattache (ou détache) le compte utilisateur de l'agent : accès au portail « Mon espace ». */
    public function linkAccount(Request $request, string $id): JsonResponse
    {
        $this->authorize('users.manage');
        $employee = $this->find($id);
        $data = $request->validate(['user_id' => ['nullable', 'uuid']]);
        DB::transaction(function () use ($employee, $data) {
            DB::table('user_organizations')->where('organization_id', $employee->organization_id)
                ->where('employee_id', $employee->id)->update(['employee_id' => null]);
            if ($data['user_id'] ?? null) {
                $updated = DB::table('user_organizations')->where('organization_id', $employee->organization_id)
                    ->where('user_id', $data['user_id'])->update(['employee_id' => $employee->id]);
                if (! $updated) {
                    throw ApiException::make('not_found', 404);
                }
            }
        });
        $this->audit()->log('permission_change', 'employees', $employee->id, newValues: ['user_id' => $data['user_id'] ?? null]);

        return response()->json(['data' => $this->present($employee->fresh(), Gate::allows('employees.view_sensitive'), detailed: true)]);
    }

    // ---------------------------------------------------------------- coordonnées

    public function storeContact(Request $request, string $id): JsonResponse
    {
        $this->authorize('employees.manage');
        $employee = $this->find($id);
        $contact = EmployeeContact::create(['employee_id' => $employee->id] + $request->validate($this->contactRules()));

        return response()->json(['data' => $this->presentContact($contact)], 201);
    }

    public function updateContact(Request $request, string $id, string $contactId): JsonResponse
    {
        $this->authorize('employees.manage');
        $contact = $this->findContact($id, $contactId);
        $contact->fill($request->validate($this->contactRules(partial: true)))->save();

        return response()->json(['data' => $this->presentContact($contact->fresh())]);
    }

    public function destroyContact(string $id, string $contactId): Response
    {
        $this->authorize('employees.manage');
        $this->findContact($id, $contactId)->delete();

        return response()->noContent();
    }

    // ---------------------------------------------------------------- portail agent

    /** Mon dossier : l'agent consulte sa propre fiche (sans permission particulière). */
    public function mine(): JsonResponse
    {
        $employee = $this->currentEmployee();

        return response()->json(['data' => $employee ? $this->present($employee, sensitive: true, detailed: true, self: true) : null]);
    }

    /** Dossier agent rattaché au compte connecté dans l'institution active, s'il existe. */
    public static function currentEmployee(): ?Employee
    {
        $tenant = app(TenantContext::class);
        $employeeId = DB::table('user_organizations')->where('organization_id', $tenant->organizationId())
            ->where('user_id', $tenant->userId())->value('employee_id');

        return $employeeId ? Employee::query()->find($employeeId) : null;
    }

    // ---------------------------------------------------------------- présentation

    private function present(Employee $employee, bool $sensitive, bool $detailed = false, bool $self = false): array
    {
        $person = $employee->person;
        $data = [
            'id' => $employee->id,
            'person_id' => $employee->person_id,
            'employee_number' => $employee->employee_number,
            'administrative_number' => $employee->administrative_number,
            'service_card_number' => $employee->service_card_number,
            'full_name' => $person?->fullName(),
            'last_name' => $person?->last_name,
            'middle_name' => $person?->middle_name,
            'first_name' => $person?->first_name,
            'sex' => $person?->sex,
            'hire_date' => $employee->hire_date?->toDateString(),
            'seniority_date' => $employee->seniority_date?->toDateString(),
            'lifecycle_status' => $employee->lifecycle_status,
            'exited_at' => $employee->exited_at?->toDateString(),
            'preferred_locale' => $employee->preferred_locale,
            'administrative_situation_id' => $employee->administrative_situation_id,
            'administrative_situation' => $employee->situation ? ['id' => $employee->situation->id, 'code' => $employee->situation->code, 'name_display' => $employee->situation->translate('label')] : null,
            'photo_document_id' => $employee->photo_document_id,
            'sensitive_visible' => $sensitive,
        ];
        if ($sensitive) {
            $data += [
                'birth_date' => $person?->birth_date?->toDateString(),
                'birth_place' => $person?->birth_place,
                'nationality_code' => $person?->nationality_code,
                'id_document_type_code' => $person?->id_document_type_code,
                'id_document_number' => $person?->id_document_number,
                'marital_status_code' => $person?->marital_status_code,
            ];
        }
        if (! $detailed) {
            return $data;
        }

        $locale = app()->getLocale();
        $assignment = DB::table('v_current_assignments as a')->where('a.employee_id', $employee->id)
            ->leftJoin('departments as d', 'd.id', '=', 'a.department_id')
            ->leftJoin('positions as p', 'p.id', '=', 'a.position_id')
            ->leftJoin('sites as s', 's.id', '=', 'a.site_id')
            ->leftJoin('employees as sup', 'sup.id', '=', 'a.supervisor_employee_id')
            ->leftJoin('people as sp', 'sp.id', '=', 'sup.person_id')
            ->first(['a.*', 'd.code as d_code', 'd.name as d_name', 'p.code as p_code', 'p.title as p_title', 's.code as s_code', 's.name as s_name',
                'sup.employee_number as sup_number', 'sp.last_name as sup_last', 'sp.middle_name as sup_middle', 'sp.first_name as sup_first']);
        $grade = DB::table('employee_grades as eg')->join('job_grades as g', 'g.id', '=', 'eg.job_grade_id')
            ->leftJoin('job_categories as c', 'c.id', '=', 'g.job_category_id')
            ->where('eg.employee_id', $employee->id)->where('eg.start_date', '<=', now()->toDateString())
            ->where(fn ($q) => $q->whereNull('eg.end_date')->orWhere('eg.end_date', '>=', now()->toDateString()))
            ->first(['eg.step', 'eg.start_date', 'g.id', 'g.code', 'g.name', 'c.id as c_id', 'c.code as c_code', 'c.name as c_name']);
        $contract = DB::table('employment_contracts as ec')->join('contract_types as t', 't.id', '=', 'ec.contract_type_id')
            ->where('ec.employee_id', $employee->id)->whereIn('ec.status', ['active', 'suspended'])->orderByDesc('ec.start_date')
            ->first(['ec.id', 'ec.reference_number', 'ec.start_date', 'ec.end_date', 'ec.status', 't.code as t_code', 't.name as t_name']);
        $n = fn ($json) => I18nText::resolve(is_string($json) ? json_decode($json, true) : $json, $locale);

        $data['current_assignment'] = $assignment ? [
            'id' => $assignment->id,
            'start_date' => $assignment->start_date,
            'department' => ['id' => $assignment->department_id, 'code' => $assignment->d_code, 'name_display' => $n($assignment->d_name)],
            'position' => $assignment->position_id ? ['id' => $assignment->position_id, 'code' => $assignment->p_code, 'name_display' => $n($assignment->p_title)] : null,
            'site' => $assignment->site_id ? ['id' => $assignment->site_id, 'code' => $assignment->s_code, 'name_display' => $n($assignment->s_name)] : null,
            'supervisor' => $assignment->supervisor_employee_id ? ['id' => $assignment->supervisor_employee_id, 'employee_number' => $assignment->sup_number,
                'full_name' => self::fullName($assignment->sup_last, $assignment->sup_middle, $assignment->sup_first)] : null,
            'function_title' => $n($assignment->function_title),
        ] : null;
        $data['current_grade'] = $grade ? [
            'id' => $grade->id, 'code' => $grade->code, 'name_display' => $n($grade->name), 'step' => $grade->step, 'since' => $grade->start_date,
            'category' => $grade->c_id ? ['id' => $grade->c_id, 'code' => $grade->c_code, 'name_display' => $n($grade->c_name)] : null,
        ] : null;
        $data['current_contract'] = $contract ? [
            'id' => $contract->id, 'reference_number' => $contract->reference_number, 'start_date' => $contract->start_date,
            'end_date' => $contract->end_date, 'status' => $contract->status, 'type' => ['code' => $contract->t_code, 'name_display' => $n($contract->t_name)],
        ] : null;
        $data['contacts'] = $employee->contacts()->orderByDesc('is_primary')->orderBy('contact_type')->get()->map(fn ($c) => $this->presentContact($c))->values();
        $data['status_history'] = $employee->statusHistory()->get()->map(fn ($h) => [
            'id' => $h->id, 'lifecycle_status' => $h->lifecycle_status, 'start_date' => $h->start_date?->toDateString(),
            'end_date' => $h->end_date?->toDateString(), 'reason' => $h->reason, 'decision_reference' => $h->decision_reference,
            'administrative_situation_id' => $h->administrative_situation_id,
        ])->values();
        $data['missing_documents'] = DB::table('v_missing_required_documents')->where('employee_id', $employee->id)
            ->get(['document_type_id', 'document_type_code', 'name'])
            ->map(fn ($r) => ['document_type_id' => $r->document_type_id, 'code' => $r->document_type_code, 'name_display' => $n($r->name)])->values();
        if (! $self) {
            $account = DB::table('user_organizations as uo')->join('users as u', 'u.id', '=', 'uo.user_id')
                ->where('uo.organization_id', $employee->organization_id)->where('uo.employee_id', $employee->id)
                ->first(['u.id', 'u.email', 'u.display_name']);
            $data['account'] = $account ? ['id' => $account->id, 'email' => $account->email, 'display_name' => $account->display_name] : null;
        }

        return $data;
    }

    private function presentContact(EmployeeContact $c): array
    {
        return ['id' => $c->id, 'contact_type' => $c->contact_type, 'label' => $c->label, 'value' => $c->value,
            'contact_name' => $c->contact_name, 'relationship' => $c->relationship, 'is_primary' => $c->is_primary];
    }

    private function find(string $id): Employee
    {
        if (! Str::isUuid($id)) {
            throw ApiException::make('not_found', 404);
        }

        return Employee::query()->with('person', 'situation')->findOrFail($id);
    }

    private function findContact(string $id, string $contactId): EmployeeContact
    {
        $employee = $this->find($id);
        if (! Str::isUuid($contactId)) {
            throw ApiException::make('not_found', 404);
        }

        return EmployeeContact::query()->where('employee_id', $employee->id)->findOrFail($contactId);
    }

    public static function fullName(?string $last, ?string $middle, ?string $first): string
    {
        return trim(implode(' ', array_filter([$last ? mb_strtoupper($last) : null, $middle ? mb_strtoupper($middle) : null, $first])));
    }

    private function referenceRule(string $domain): Exists
    {
        $org = $this->tenant()->organizationId();

        return Rule::exists('reference_values', 'id')->where('domain', $domain)
            ->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $org));
    }

    private function contactRules(bool $partial = false): array
    {
        $p = $partial ? 'sometimes' : 'required';

        return [
            'contact_type' => [$p, Rule::in(EmployeeContact::TYPES)],
            'label' => ['sometimes', 'nullable', 'string', 'max:60'],
            'value' => [$p, 'string', 'max:1000'],
            'contact_name' => ['sometimes', 'nullable', 'required_if:contact_type,emergency_contact', 'string', 'max:150'],
            'relationship' => ['sometimes', 'nullable', 'string', 'max:60'],
            'is_primary' => ['sometimes', 'boolean'],
        ];
    }

    private function rules(?Employee $employee): array
    {
        $org = $this->tenant()->organizationId();
        $p = $employee ? 'sometimes' : 'required';
        $existsOrg = fn (string $table, bool $soft = false) => tap(Rule::exists($table, 'id')->where('organization_id', $org), fn ($r) => $soft ? $r->whereNull('deleted_at') : null);

        $rules = [
            'last_name' => [$p, 'string', 'max:100'],
            'middle_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'first_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'sex' => [$p, Rule::in(['M', 'F'])],
            'birth_date' => ['sometimes', 'nullable', 'date', 'before:today'],
            'birth_place' => ['sometimes', 'nullable', 'string', 'max:150'],
            'nationality_code' => ['sometimes', 'nullable', 'string', 'size:2', 'alpha'],
            'id_document_type_code' => ['sometimes', 'nullable', 'string', 'max:50', 'required_with:id_document_number'],
            'id_document_number' => ['sometimes', 'nullable', 'string', 'max:60'],
            'marital_status_code' => ['sometimes', 'nullable', 'string', 'max:50'],
            'employee_number' => ['sometimes', 'nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9_.\-\/]+$/',
                Rule::unique('employees', 'employee_number')->where('organization_id', $org)->ignore($employee?->id)],
            'administrative_number' => ['sometimes', 'nullable', 'string', 'max:50',
                Rule::unique('employees', 'administrative_number')->where('organization_id', $org)->ignore($employee?->id)],
            'service_card_number' => ['sometimes', 'nullable', 'string', 'max:50'],
            'hire_date' => [$p, 'date'],
            'seniority_date' => ['sometimes', 'nullable', 'date'],
            'preferred_locale' => ['sometimes', 'nullable', Rule::in(config('sigrh.locales'))],
        ];
        if ($employee) {
            $rules['photo_document_id'] = ['sometimes', 'nullable', 'uuid', Rule::exists('documents', 'id')->where('organization_id', $org)->where('employee_id', $employee->id)];

            return $rules;
        }

        return $rules + [
            'administrative_situation_id' => ['nullable', 'uuid', $this->referenceRule('administrative_situation')],
            'lifecycle_status' => ['nullable', Rule::in(['pre_hire', 'active'])],
            'status_reason' => ['nullable', 'string', 'max:2000'],
            'decision_reference' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'emergency_contact_name' => ['nullable', 'string', 'max:150'],
            'emergency_contact_phone' => ['nullable', 'required_with:emergency_contact_name', 'string', 'max:50'],
            'emergency_contact_relationship' => ['nullable', 'string', 'max:60'],
            'department_id' => ['nullable', 'uuid', $existsOrg('departments', true)],
            'position_id' => ['nullable', 'uuid', $existsOrg('positions', true)],
            'site_id' => ['nullable', 'uuid', $existsOrg('sites', true)],
            'supervisor_employee_id' => ['nullable', 'uuid', $existsOrg('employees', true)],
            'job_grade_id' => ['nullable', 'uuid', $existsOrg('job_grades')],
            'grade_step' => ['nullable', 'integer', 'between:1,99'],
        ];
    }
}
