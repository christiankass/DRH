<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Connexion par e-mail et mot de passe.
 *
 * Le compte est lu par la fonction SECURITY DEFINER app_find_user_for_login (la RLS interdit
 * toute lecture avant que l'identité soit établie). Chaque tentative est écrite dans
 * login_history ; le compte est verrouillé après N échecs consécutifs.
 */
class AuthenticationService
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly AuditLogger $audit,
        private readonly Request $request,
    ) {}

    /** @return array{user: User, token: string, expires_at: Carbon} */
    public function login(string $email, string $password, string $deviceName): array
    {
        $row = DB::selectOne('select * from app_find_user_for_login(?)', [$email]);

        if ($row === null) {
            Hash::check($password, '$2y$12$'.str_repeat('a', 53)); // temps constant
            $this->history(null, $email, false, 'unknown_account');
            throw ApiException::make('invalid_credentials', 401);
        }

        $this->tenant->setUser($row->id);
        $user = User::findOrFail($row->id);
        $organizationId = $this->firstOrganization($row->organization_ids);

        if ($user->status === 'disabled') {
            $this->history($user->id, $email, false, 'disabled', $organizationId);
            throw ApiException::make('account_disabled', 403);
        }
        if ($user->status === 'locked') {
            $this->history($user->id, $email, false, 'locked', $organizationId);
            throw ApiException::make('account_locked', 403);
        }

        if (! $row->password_hash || ! Hash::check($password, $row->password_hash)) {
            $failed = $user->failed_login_count + 1;
            $user->forceFill([
                'failed_login_count' => $failed,
                'status' => $failed >= config('sigrh.auth.max_failed_attempts') ? 'locked' : $user->status,
            ])->save();
            $this->history($user->id, $email, false, 'invalid_password', $organizationId);
            throw ApiException::make($user->status === 'locked' ? 'account_locked' : 'invalid_credentials', $user->status === 'locked' ? 403 : 401);
        }

        if ($user->status !== 'active') {
            $this->history($user->id, $email, false, 'status_'.$user->status, $organizationId);
            throw ApiException::make('account_disabled', 403);
        }

        if ($user->mfa_enabled) {
            // Second facteur TOTP : prochain incrément du lot L01. Aucun jeton sans lui.
            $this->history($user->id, $email, false, 'mfa_required', $organizationId);
            throw ApiException::make('mfa_required', 403);
        }

        if (Hash::needsRehash($row->password_hash)) {
            $user->forceFill(['password_hash' => Hash::make($password)]);
        }
        $user->forceFill(['failed_login_count' => 0, 'last_login_at' => now()])->save();

        $expiresAt = now()->addMinutes(config('sigrh.auth.token_ttl_minutes'));
        $token = $user->createToken($deviceName, ['*'], $expiresAt);

        $this->history($user->id, $email, true, null, $organizationId);
        $this->audit->log('login', 'users', $user->id, organizationId: $organizationId, userId: $user->id);

        return ['user' => $user, 'token' => $token->plainTextToken, 'expires_at' => $expiresAt];
    }

    public function logout(User $user): void
    {
        $user->currentAccessToken()?->delete();
        $this->audit->log('logout', 'users', $user->id, userId: $user->id);
    }

    private function history(?string $userId, string $email, bool $success, ?string $reason, ?string $organizationId = null): void
    {
        DB::table('login_history')->insert([
            'user_id' => $userId,
            'email_attempted' => mb_substr($email, 0, 255),
            'organization_id' => $organizationId,
            'success' => $success,
            'failure_reason' => $reason,
            'ip_address' => $this->request->ip(),
            'user_agent' => mb_substr((string) $this->request->userAgent(), 0, 1000) ?: null,
        ]);
    }

    /** Premier identifiant d'un tableau PostgreSQL uuid[] renvoyé sous forme de texte. */
    private function firstOrganization(?string $pgArray): ?string
    {
        $ids = array_filter(explode(',', trim((string) $pgArray, '{}')));

        return $ids[0] ?? null;
    }
}
