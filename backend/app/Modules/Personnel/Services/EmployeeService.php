<?php

namespace App\Modules\Personnel\Services;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Personnel\Models\Employee;
use App\Modules\Personnel\Models\EmployeeContact;
use App\Modules\Personnel\Models\EmployeeStatusHistory;
use App\Modules\Personnel\Models\Person;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cycle de vie du dossier agent (§4.1) : engagement, mise à jour de l'identité, changements de
 * statut historisés (aucun historique n'est écrasé, RG011).
 */
class EmployeeService
{
    public const PERSON_FIELDS = ['last_name', 'middle_name', 'first_name', 'sex', 'birth_date', 'birth_place', 'nationality_code',
        'id_document_type_code', 'id_document_number', 'marital_status_code'];

    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * Engagement : retrouve la personne si sa pièce d'identité est déjà connue (agent partagé
     * entre institutions, §3.4), crée le dossier, son statut initial, ses coordonnées et, au
     * besoin, son affectation et son grade initiaux.
     */
    public function hire(array $data): Employee
    {
        return DB::transaction(function () use ($data) {
            $personId = $this->resolvePerson($data);
            if (Employee::query()->withTrashed()->where('person_id', $personId)->exists()) {
                throw ApiException::make('employee_exists', 409);
            }

            $hireDate = CarbonImmutable::parse($data['hire_date']);
            $status = $data['lifecycle_status'] ?? ($hireDate->isFuture() ? 'pre_hire' : 'active');
            $employee = Employee::create([
                'person_id' => $personId,
                'employee_number' => $data['employee_number'] ?? $this->nextEmployeeNumber($hireDate),
                'administrative_number' => $data['administrative_number'] ?? null,
                'service_card_number' => $data['service_card_number'] ?? null,
                'hire_date' => $hireDate->toDateString(),
                'seniority_date' => $data['seniority_date'] ?? null,
                'lifecycle_status' => $status,
                'administrative_situation_id' => $data['administrative_situation_id'] ?? null,
                'preferred_locale' => $data['preferred_locale'] ?? null,
                'created_by' => $this->tenant->userId(),
                'updated_by' => $this->tenant->userId(),
            ]);

            EmployeeStatusHistory::create([
                'employee_id' => $employee->id, 'lifecycle_status' => $status,
                'administrative_situation_id' => $employee->administrative_situation_id,
                'start_date' => $hireDate->toDateString(), 'reason' => $data['status_reason'] ?? null,
                'decision_reference' => $data['decision_reference'] ?? null, 'created_by' => $this->tenant->userId(),
            ]);

            foreach (['phone', 'email', 'address'] as $type) {
                if (! empty($data[$type])) {
                    EmployeeContact::create(['employee_id' => $employee->id, 'contact_type' => $type, 'value' => $data[$type], 'is_primary' => true]);
                }
            }
            if (! empty($data['emergency_contact_name']) && ! empty($data['emergency_contact_phone'])) {
                EmployeeContact::create([
                    'employee_id' => $employee->id, 'contact_type' => 'emergency_contact', 'value' => $data['emergency_contact_phone'],
                    'contact_name' => $data['emergency_contact_name'], 'relationship' => $data['emergency_contact_relationship'] ?? null,
                ]);
            }

            if (! empty($data['department_id'])) {
                DB::table('employee_assignments')->insert([
                    'id' => (string) Str::uuid7(), 'organization_id' => $employee->organization_id, 'employee_id' => $employee->id,
                    'department_id' => $data['department_id'], 'position_id' => $data['position_id'] ?? null,
                    'site_id' => $data['site_id'] ?? null, 'supervisor_employee_id' => $data['supervisor_employee_id'] ?? null,
                    'is_primary' => true, 'start_date' => $hireDate->toDateString(),
                    'status' => $hireDate->isFuture() ? 'planned' : 'active', 'created_by' => $this->tenant->userId(),
                ]);
            }
            if (! empty($data['job_grade_id'])) {
                DB::table('employee_grades')->insert([
                    'id' => (string) Str::uuid7(), 'organization_id' => $employee->organization_id, 'employee_id' => $employee->id,
                    'job_grade_id' => $data['job_grade_id'], 'step' => $data['grade_step'] ?? null, 'start_date' => $hireDate->toDateString(),
                ]);
            }

            return $employee;
        });
    }

    /** Mise à jour de l'identité (personne) et du dossier (agent). */
    public function update(Employee $employee, array $data): Employee
    {
        return DB::transaction(function () use ($employee, $data) {
            $personData = array_intersect_key($data, array_flip(self::PERSON_FIELDS));
            if ($personData !== []) {
                $employee->person->fill($personData)->save();
            }
            $employeeData = array_intersect_key($data, array_flip(['employee_number', 'administrative_number', 'service_card_number',
                'hire_date', 'seniority_date', 'preferred_locale', 'photo_document_id']));
            $employee->fill($employeeData + ['updated_by' => $this->tenant->userId()])->save();

            return $employee;
        });
    }

    /**
     * Changement de statut ou de situation administrative à une date : la période en cours est
     * close la veille et une nouvelle est ouverte (pas de chevauchement, contrainte d'exclusion).
     */
    public function changeStatus(Employee $employee, string $status, string $effectiveDate, ?string $situationId = null,
        ?string $reason = null, ?string $decisionReference = null): Employee
    {
        $date = CarbonImmutable::parse($effectiveDate);
        if ($date->lt(CarbonImmutable::parse($employee->hire_date))) {
            throw ApiException::make('date_before_hire', 422);
        }

        return DB::transaction(function () use ($employee, $status, $date, $situationId, $reason, $decisionReference) {
            $current = EmployeeStatusHistory::query()->where('employee_id', $employee->id)
                ->whereNull('end_date')->orderByDesc('start_date')->first();
            if ($current && $date->lte(CarbonImmutable::parse($current->start_date))) {
                throw ApiException::make('date_before_current_status', 422);
            }
            $current?->update(['end_date' => $date->subDay()->toDateString()]);

            EmployeeStatusHistory::create([
                'employee_id' => $employee->id, 'lifecycle_status' => $status,
                'administrative_situation_id' => $situationId ?? $employee->administrative_situation_id,
                'start_date' => $date->toDateString(), 'reason' => $reason, 'decision_reference' => $decisionReference,
                'created_by' => $this->tenant->userId(),
            ]);
            $employee->fill([
                'lifecycle_status' => $status,
                'administrative_situation_id' => $situationId ?? $employee->administrative_situation_id,
                'exited_at' => $status === 'exited' ? $date->toDateString() : null,
                'updated_by' => $this->tenant->userId(),
            ])->save();

            return $employee;
        });
    }

    /** Identifiant de la personne (existante ou créée). */
    private function resolvePerson(array $data): string
    {
        if (! empty($data['person_id'])) {
            // Personne déjà connue de l'institution (candidat engagé, M04).
            return $data['person_id'];
        }
        if (! empty($data['id_document_type_code']) && ! empty($data['id_document_number'])) {
            $existing = DB::selectOne('SELECT app_find_person_by_identity(?, ?) AS id', [$data['id_document_type_code'], $data['id_document_number']])?->id;
            if ($existing) {
                // Personne déjà connue (éventuellement d'une autre institution, dont la fiche n'est
                // pas lisible avant l'engagement) : le nouveau dossier s'y rattache.
                return $existing;
            }
        }

        return Person::create(array_intersect_key($data, array_flip(self::PERSON_FIELDS)))->id;
    }

    /** Matricule interne : <CODE>-<AAAA>-<n° sur 5 chiffres>, unique dans l'institution (RG003). */
    public function nextEmployeeNumber(CarbonImmutable $hireDate): string
    {
        $code = DB::table('organizations')->where('id', $this->tenant->organizationId())->value('code');
        $prefix = "{$code}-{$hireDate->year}-";
        $last = Employee::query()->withTrashed()->where('employee_number', 'like', $prefix.'%')
            ->orderByDesc('employee_number')->value('employee_number');
        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }
}
