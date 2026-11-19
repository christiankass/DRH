<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Connexion par e-mail et mot de passe.
 *
 * Le compte est lu par la fonction SECURITY DEFINER app_find_user_for_login (la RLS interdit
 * toute lecture avant que l'identité soit établie). Chaque tentative est écrite dans
 * login_history ; le compte est verrouillé après N échecs consécutifs (mot de passe ou code).
 *
 * Compte avec vérification en deux étapes : le mot de passe correct ne donne pas de jeton
 * d'accès mais un « jeton d'étape » chiffré, de courte durée, à échanger avec un code TOTP ou
 * un code de secours (verifyMfa).
 */
class AuthenticationService
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly AuditLogger $audit,
        private readonly Request $request,
        private readonly MfaService $mfa,
    ) {}

    /**
     * @return array{user: User, token: string, expires_at: Carbon}|array{mfa_required: true, challenge_token: string, expires_at: Carbon}
     */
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

        if (Hash::needsRehash($row->password_hash)) {
            $user->forceFill(['password_hash' => Hash::make($password)]);
        }

        if ($user->mfa_enabled) {
            // Aucun jeton d'accès sans le second facteur.
            $user->save();
            $this->history($user->id, $email, false, 'mfa_pending', $organizationId);
            $expiresAt = now()->addMinutes(config('sigrh.auth.mfa_challenge_ttl_minutes'));

            return [
                'mfa_required' => true,
                'challenge_token' => Crypt::encryptString(json_encode([
                    'u' => $user->id,
                    'e' => $expiresAt->getTimestamp(),
                    'd' => mb_substr($deviceName, 0, 100),
                    // Un changement de mot de passe entre les deux étapes invalide l'étape.
                    'p' => hash('sha256', (string) $user->password_hash),
                ])),
                'expires_at' => $expiresAt,
            ];
        }

        return $this->issueToken($user, $email, $deviceName, $organizationId, mfaUsed: false);
    }

    /**
     * Seconde étape : code TOTP à 6 chiffres ou code de secours.
     *
     * @return array{user: User, token: string, expires_at: Carbon}
     */
    public function verifyMfa(string $challengeToken, string $code): array
    {
        try {
            $challenge = json_decode(Crypt::decryptString($challengeToken), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            throw ApiException::make('mfa_challenge_expired', 401);
        }
        if (! is_array($challenge) || ($challenge['e'] ?? 0) < time() || ! is_string($challenge['u'] ?? null)) {
            throw ApiException::make('mfa_challenge_expired', 401);
        }

        $this->tenant->setUser($challenge['u']);
        $user = User::find($challenge['u']);
        if ($user === null || ! hash_equals((string) ($challenge['p'] ?? ''), hash('sha256', (string) $user->password_hash))) {
            throw ApiException::make('mfa_challenge_expired', 401);
        }
        $organizationId = $this->firstOrganization(
            DB::selectOne('select organization_ids from app_find_user_for_login(?)', [$user->email])?->organization_ids
        );

        if ($user->status === 'locked') {
            $this->history($user->id, $user->email, false, 'locked', $organizationId);
            throw ApiException::make('account_locked', 403);
        }
        if ($user->status !== 'active' || ! $user->mfa_enabled) {
            $this->history($user->id, $user->email, false, 'status_'.$user->status, $organizationId);
            throw ApiException::make('account_disabled', 403);
        }

        if (! $this->mfa->check($user, $code)) {
            $failed = $user->failed_login_count + 1;
            $locked = $failed >= config('sigrh.auth.max_failed_attempts');
            $user->forceFill(['failed_login_count' => $failed, 'status' => $locked ? 'locked' : $user->status])->save();
            $this->history($user->id, $user->email, false, 'invalid_mfa_code', $organizationId);
            if ($locked) {
                throw ApiException::make('account_locked', 403);
            }
            throw ApiException::make('mfa_invalid_code', 422, ['code' => [__('api.errors.mfa_invalid_code')]]);
        }

        return $this->issueToken($user, $user->email, (string) ($challenge['d'] ?? 'web'), $organizationId, mfaUsed: true);
    }

    /** @return array{user: User, token: string, expires_at: Carbon} */
    private function issueToken(User $user, string $email, string $deviceName, ?string $organizationId, bool $mfaUsed): array
    {
        $user->forceFill(['failed_login_count' => 0, 'last_login_at' => now()])->save();

        $expiresAt = now()->addMinutes(config('sigrh.auth.token_ttl_minutes'));
        $token = $user->createToken($deviceName ?: 'web', ['*'], $expiresAt);

        $this->history($user->id, $email, true, null, $organizationId, $mfaUsed);
        $this->audit->log('login', 'users', $user->id, organizationId: $organizationId, userId: $user->id);

        return ['user' => $user, 'token' => $token->plainTextToken, 'expires_at' => $expiresAt];
    }

    public function logout(User $user): void
    {
        $user->currentAccessToken()?->delete();
        $this->audit->log('logout', 'users', $user->id, userId: $user->id);
    }

    private function history(?string $userId, string $email, bool $success, ?string $reason, ?string $organizationId = null, bool $mfaUsed = false): void
    {
        DB::table('login_history')->insert([
            'user_id' => $userId,
            'email_attempted' => mb_substr($email, 0, 255),
            'organization_id' => $organizationId,
            'success' => $success,
            'failure_reason' => $reason,
            'mfa_used' => $mfaUsed,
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
