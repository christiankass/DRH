<?php

namespace App\Modules\Identity\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Identity\Services\MfaService;
use App\Modules\Identity\Services\PasswordService;
use App\Modules\Identity\Services\RoleAssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Administration des comptes de l'institution active (M01).
 *
 * Un compte est global (une adresse e-mail = un compte) et peut être rattaché à plusieurs
 * institutions. L'administrateur d'une institution gère le rattachement à SON institution
 * (actif ou suspendu) et les rôles qu'il y détient ; il ne voit rien des autres rattachements.
 */
class UserController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('users.view');
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['invited', 'active', 'locked', 'disabled', 'suspended'])],
            'role_id' => ['nullable', 'uuid'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = $this->baseQuery()
            ->when($filters['q'] ?? null, function ($q, $term) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                $q->where(fn ($w) => $w->where('users.email', 'ilike', $like)->orWhere('users.display_name', 'ilike', $like));
            })
            ->when($filters['status'] ?? null, fn ($q, $status) => $status === 'suspended'
                ? $q->where('uo.status', 'suspended')
                : $q->where('users.status', $status)->where('uo.status', 'active'))
            ->when($filters['role_id'] ?? null, fn ($q, $roleId) => $q->whereExists(fn ($e) => $e->from('user_role_assignments as f')
                ->whereColumn('f.user_id', 'users.id')->where('f.organization_id', $this->tenant->organizationId())->where('f.role_id', $roleId)))
            ->orderBy('users.display_name');

        $page = $query->paginate($filters['per_page'] ?? 25);
        $roles = $this->assignmentsFor($page->getCollection()->pluck('id')->all());

        return response()->json([
            'data' => $page->getCollection()->map(fn ($u) => $this->present($u, $roles[$u->id] ?? []))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $this->authorize('users.view');
        $user = $this->findMember($id);

        $logins = DB::table('login_history')
            ->where('user_id', $user->id)
            ->orderByDesc('occurred_at')->limit(10)
            ->get(['occurred_at', 'success', 'failure_reason', 'ip_address', 'mfa_used']);

        return response()->json(['data' => [
            ...$this->present($user, $this->assignmentsFor([$user->id])[$user->id] ?? []),
            'recent_logins' => $logins,
        ]]);
    }

    /**
     * Crée un compte (statut « invited », invitation par e-mail) ou rattache à l'institution un
     * compte existant de la même adresse.
     */
    public function store(Request $request, PasswordService $passwords, RoleAssignmentService $assignments): JsonResponse
    {
        $this->authorize('users.manage');
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'display_name' => ['required', 'string', 'max:150'],
            'locale' => ['nullable', Rule::in(config('sigrh.locales'))],
            'assignments' => ['nullable', 'array', 'max:20'],
            ...RoleAssignmentService::rules('assignments'),
        ]);
        $email = mb_strtolower(trim($data['email']));
        $organizationId = $this->tenant->organizationId();

        $existing = DB::selectOne('select id from app_find_user_for_login(?)', [$email]);
        if ($existing && DB::table('user_organizations')->where('user_id', $existing->id)->exists()) {
            throw ApiException::make('user_already_member', 409);
        }

        $user = DB::transaction(function () use ($data, $email, $existing, $organizationId, $assignments) {
            if ($existing) {
                $userId = $existing->id;
            } else {
                $userId = (string) Str::uuid7();
                DB::table('users')->insert([
                    'id' => $userId, 'email' => $email, 'display_name' => trim($data['display_name']),
                    'locale' => $data['locale'] ?? app()->getLocale(), 'status' => 'invited',
                ]);
            }
            DB::table('user_organizations')->insert([
                'organization_id' => $organizationId, 'user_id' => $userId,
                'is_default' => ! $existing, 'granted_by' => $this->tenant->userId(),
            ]);
            $user = User::findOrFail($userId);
            $assignments->replace(request()->user(), $user, $data['assignments'] ?? []);

            return $user;
        });

        if (! $existing) {
            $passwords->sendInvitation($user, $this->organizationName());
        }
        $this->audit->log($existing ? 'user_attached' : 'user_invited', 'users', $user->id, newValues: ['email' => $email]);

        return response()->json(['data' => [
            ...$this->present($this->findMember($user->id), $this->assignmentsFor([$user->id])[$user->id] ?? []),
            'attached_existing_account' => (bool) $existing,
        ]], 201);
    }

    /** Nom affiché, langue et rattachement (actif / suspendu) dans l'institution active. */
    public function update(Request $request, string $id): JsonResponse
    {
        $this->authorize('users.manage');
        $user = $this->findMember($id);
        $data = $request->validate([
            'display_name' => ['sometimes', 'string', 'max:150'],
            'locale' => ['sometimes', Rule::in(config('sigrh.locales'))],
            'membership_status' => ['sometimes', Rule::in(['active', 'suspended'])],
        ]);

        if (isset($data['membership_status'])) {
            $this->forbidSelf($user);
            DB::table('user_organizations')
                ->where('organization_id', $this->tenant->organizationId())->where('user_id', $user->id)
                ->update(['status' => $data['membership_status'], 'updated_at' => now()]);
            $this->audit->log('membership_'.$data['membership_status'], 'users', $user->id, sensitive: true);
        }
        $user->forceFill(array_intersect_key($data, array_flip(['display_name', 'locale'])))->save();

        return $this->show($user->id);
    }

    /** Lève le verrouillage après trop d'échecs de connexion. */
    public function unlock(string $id): JsonResponse
    {
        $this->authorize('users.manage');
        $user = $this->findMember($id);
        if ($user->status === 'locked') {
            $user->forceFill(['status' => 'active', 'failed_login_count' => 0])->save();
            $this->audit->log('user_unlocked', 'users', $user->id, sensitive: true);
        }

        return $this->show($user->id);
    }

    /** Téléphone perdu : la vérification en deux étapes devra être réactivée par le titulaire. */
    public function resetMfa(string $id, MfaService $mfa): JsonResponse
    {
        $this->authorize('users.manage');
        $user = $this->findMember($id);
        $this->forbidSelf($user);
        $mfa->resetByAdministrator($user);

        return $this->show($user->id);
    }

    public function resendInvitation(string $id, PasswordService $passwords): Response
    {
        $this->authorize('users.manage');
        $user = $this->findMember($id);
        if ($user->status !== 'invited') {
            throw ApiException::make('conflict', 409);
        }
        $passwords->sendInvitation($user, $this->organizationName());

        return response()->noContent();
    }

    /** Remplace les rôles du compte dans l'institution active. */
    public function updateRoles(Request $request, string $id, RoleAssignmentService $assignments): JsonResponse
    {
        $this->authorize('users.manage');
        $user = $this->findMember($id);
        $data = $request->validate([
            'assignments' => ['present', 'array', 'max:20'],
            ...RoleAssignmentService::rules('assignments'),
        ]);
        DB::transaction(fn () => $assignments->replace($request->user(), $user, $data['assignments']));

        return $this->show($user->id);
    }

    private function baseQuery()
    {
        return User::query()
            ->join('user_organizations as uo', fn ($j) => $j->on('uo.user_id', '=', 'users.id')
                ->where('uo.organization_id', '=', $this->tenant->organizationId()))
            ->select('users.*', 'uo.status as membership_status', 'uo.valid_from as member_since', 'uo.employee_id');
    }

    private function findMember(string $id): User
    {
        if (! Str::isUuid($id)) {
            throw ApiException::make('not_found', 404);
        }

        return $this->baseQuery()->where('users.id', $id)->firstOrFail();
    }

    private function forbidSelf(User $user): void
    {
        if ($user->id === $this->tenant->userId()) {
            throw ApiException::make('self_modification_forbidden', 403);
        }
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function assignmentsFor(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return DB::table('user_role_assignments as a')
            ->join('roles as r', 'r.id', '=', 'a.role_id')
            ->where('a.organization_id', $this->tenant->organizationId())
            ->whereIn('a.user_id', $userIds)
            ->orderBy('r.code')
            ->get(['a.id', 'a.user_id', 'a.role_id', 'r.code', 'r.name', 'a.scope_type', 'a.scope_id', 'a.valid_from', 'a.valid_to'])
            ->groupBy('user_id')
            ->map(fn ($rows) => $rows->map(function ($a) {
                $name = json_decode($a->name, true);

                return [
                    'id' => $a->id, 'role_id' => $a->role_id, 'role_code' => $a->code,
                    'role_name' => $name, 'role_name_display' => I18nText::resolve($name),
                    'scope_type' => $a->scope_type, 'scope_id' => $a->scope_id,
                    'valid_from' => $a->valid_from, 'valid_to' => $a->valid_to,
                ];
            })->values()->all())
            ->all();
    }

    private function present(User $user, array $assignments): array
    {
        return [
            'id' => $user->id,
            'email' => $user->email,
            'display_name' => $user->display_name,
            'locale' => $user->locale,
            'status' => $user->status,
            'membership_status' => $user->membership_status,
            'member_since' => $user->member_since,
            'employee_id' => $user->employee_id,
            'mfa_enabled' => $user->mfa_enabled,
            'is_platform_admin' => $user->is_platform_admin,
            'last_login_at' => $user->last_login_at?->toIso8601ZuluString(),
            'assignments' => $assignments,
        ];
    }

    /** @return array{fr?: string, en?: string} */
    private function organizationName(): array
    {
        $active = request()->attributes->get('organization');

        return $active?->name ?: ['fr' => (string) $active?->acronym];
    }
}
