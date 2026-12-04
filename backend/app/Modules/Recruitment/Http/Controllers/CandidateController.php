<?php

namespace App\Modules\Recruitment\Http\Controllers;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Http\CrudController;
use App\Modules\Personnel\Models\Person;
use App\Modules\Personnel\Services\EmployeeService;
use App\Modules\Recruitment\Models\Candidate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Candidats : l'identité est enregistrée dans people (retrouvée par la pièce d'identité si la
 * personne est déjà connue) et sera réutilisée telle quelle à l'engagement. Le consentement au
 * traitement des données est obligatoire.
 */
class CandidateController extends CrudController
{
    private const CANDIDATE_FIELDS = ['email', 'phone', 'highest_degree', 'years_of_experience'];

    protected function model(): string
    {
        return Candidate::class;
    }

    protected function table(): string
    {
        return 'candidates';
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
        $request->validate(['search' => ['nullable', 'string', 'max:100']]);

        return Candidate::query()->with('person')->withCount('applications')
            ->when($request->query('search'), function ($q, $s) {
                $like = '%'.mb_strtolower($s).'%';
                $q->where(fn ($q) => $q->whereHas('person', fn ($p) => $p->whereRaw("lower(last_name || ' ' || coalesce(middle_name, '') || ' ' || coalesce(first_name, '')) like ?", [$like]))
                    ->orWhereRaw('lower(email::text) like ?', [$like]));
            })
            ->orderByDesc('created_at');
    }

    protected function inUse(Model $model): bool
    {
        return $model->applications()->exists();
    }

    protected function rules(?Model $model): array
    {
        $p = $model ? 'sometimes' : 'required';

        return [
            'last_name' => [$p, 'string', 'max:100'],
            'middle_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'first_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'sex' => [$p, Rule::in(['M', 'F'])],
            'birth_date' => ['sometimes', 'nullable', 'date', 'before:today'],
            'birth_place' => ['sometimes', 'nullable', 'string', 'max:150'],
            'nationality_code' => ['sometimes', 'nullable', 'string', 'size:2', 'alpha'],
            'id_document_type_code' => ['sometimes', 'nullable', 'string', 'max:50', 'required_with:id_document_number'],
            'id_document_number' => ['sometimes', 'nullable', 'string', 'max:60'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'highest_degree' => ['sometimes', 'nullable', 'string', 'max:150'],
            'years_of_experience' => ['sometimes', 'nullable', 'numeric', 'between:0,99'],
            'consent' => $model ? ['sometimes'] : ['accepted'],
        ];
    }

    /** Création : rattachement à la personne existante ou création de la fiche d'identité. */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('recruitment.manage');
        $data = $this->validated($request, null);
        $candidate = DB::transaction(function () use ($data) {
            $personId = null;
            if (! empty($data['id_document_type_code']) && ! empty($data['id_document_number'])) {
                $personId = DB::selectOne('SELECT app_find_person_by_identity(?, ?) AS id', [$data['id_document_type_code'], $data['id_document_number']])?->id;
            }
            if ($personId && Candidate::query()->where('person_id', $personId)->exists()) {
                throw ApiException::make('candidate_exists', 409);
            }
            $personId ??= Person::create(array_intersect_key($data, array_flip(EmployeeService::PERSON_FIELDS)))->id;

            return Candidate::create(['person_id' => $personId, 'consent_given_at' => now()] + array_intersect_key($data, array_flip(self::CANDIDATE_FIELDS)));
        });
        $this->audit()->log('create', 'candidates', $candidate->id);

        return response()->json(['data' => $this->present($candidate->fresh())], 201);
    }

    protected function prepare(array $data, ?Model $model): array
    {
        // Le consentement n'est recueilli qu'à la création (date conservée).
        unset($data['consent']);

        return $data;
    }

    protected function saved(Model $model, array $data, bool $created): void
    {
        // Modification : identité mise à jour dans people (si l'institution en a la charge).
        $person = array_intersect_key($data, array_flip(EmployeeService::PERSON_FIELDS));
        if (! $created && $person !== []) {
            $model->person?->fill($person)->save();
        }
    }

    protected function present(Model $c): array
    {
        /** @var Candidate $c */
        $p = $c->person;
        $name = trim(implode(' ', array_filter([$p?->last_name, $p?->middle_name, $p?->first_name])));

        return ['id' => $c->id, 'person_id' => $c->person_id, 'full_name' => $name, 'last_name' => $p?->last_name, 'middle_name' => $p?->middle_name,
            'first_name' => $p?->first_name, 'sex' => $p?->sex, 'birth_date' => $p?->birth_date?->toDateString(), 'birth_place' => $p?->birth_place,
            'nationality_code' => $p?->nationality_code, 'id_document_type_code' => $p?->id_document_type_code, 'id_document_number' => $p?->id_document_number,
            'email' => $c->email, 'phone' => $c->phone, 'highest_degree' => $c->highest_degree,
            'years_of_experience' => $c->years_of_experience !== null ? (float) $c->years_of_experience : null,
            'consent_given_at' => $c->consent_given_at?->toIso8601String(), 'applications_count' => $c->applications_count ?? $c->applications()->count(),
            'label' => $name.($c->email ? ' · '.$c->email : '')];
    }
}
