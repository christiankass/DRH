<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Exceptions\ApiException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Vérification en deux étapes (TOTP) : activation en deux temps (secret en attente, puis code
 * confirmé), désactivation, codes de secours à usage unique.
 *
 * Le secret est chiffré par l'application (cast « encrypted », clé APP_KEY). Les codes de
 * secours sont hachés (SHA-256) puis chiffrés : ils ne sont visibles qu'à leur génération.
 */
class MfaService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Étape 1 : nouveau secret en attente (mfa_enabled reste false tant que le code n'est pas
     * confirmé). Refusé si la vérification est déjà active.
     *
     * @return array{secret: string, otpauth_uri: string}
     */
    public function begin(User $user): array
    {
        if ($user->mfa_enabled) {
            throw ApiException::make('mfa_already_enabled', 409);
        }
        $secret = Totp::generateSecret();
        $user->forceFill(['mfa_secret_encrypted' => $secret, 'mfa_confirmed_at' => null, 'mfa_last_used_step' => null])->save();

        return [
            'secret' => $secret,
            'otpauth_uri' => Totp::provisioningUri($secret, $user->email, config('sigrh.auth.mfa_issuer')),
        ];
    }

    /**
     * Étape 2 : confirmation par un premier code ; renvoie les codes de secours (une seule fois).
     *
     * @return list<string>
     */
    public function confirm(User $user, string $code): array
    {
        if ($user->mfa_enabled) {
            throw ApiException::make('mfa_already_enabled', 409);
        }
        if (! $user->mfa_secret_encrypted) {
            throw ApiException::make('mfa_not_started', 409);
        }
        $step = Totp::verify($user->mfa_secret_encrypted, $code);
        if ($step === null) {
            throw ApiException::make('mfa_invalid_code', 422, ['code' => [__('api.errors.mfa_invalid_code')]]);
        }

        $codes = $this->newRecoveryCodes();
        $user->forceFill([
            'mfa_enabled' => true,
            'mfa_confirmed_at' => now(),
            'mfa_last_used_step' => $step,
            'mfa_recovery_codes_encrypted' => json_encode(array_map([$this, 'hashCode'], $codes)),
        ])->save();
        $user->tokens()->where('id', '!=', $user->currentAccessToken()?->getKey())->delete();
        $this->audit->log('mfa_enabled', 'users', $user->id, sensitive: true, userId: $user->id);

        return $codes;
    }

    /** Désactivation par le titulaire : mot de passe et code (ou code de secours) exigés. */
    public function disable(User $user, string $password, string $code): void
    {
        $this->assertPassword($user, $password);
        if (! $user->mfa_enabled) {
            throw ApiException::make('mfa_not_enabled', 409);
        }
        if (! $this->check($user, $code)) {
            throw ApiException::make('mfa_invalid_code', 422, ['code' => [__('api.errors.mfa_invalid_code')]]);
        }
        $this->clear($user);
        $this->audit->log('mfa_disabled', 'users', $user->id, sensitive: true, userId: $user->id);
    }

    /** Réinitialisation par un administrateur (téléphone perdu) : le compte devra la réactiver. */
    public function resetByAdministrator(User $user): void
    {
        $this->clear($user);
        $user->tokens()->delete();
        $this->audit->log('mfa_reset', 'users', $user->id, sensitive: true);
    }

    /** @return list<string> */
    public function regenerateRecoveryCodes(User $user, string $password): array
    {
        $this->assertPassword($user, $password);
        if (! $user->mfa_enabled) {
            throw ApiException::make('mfa_not_enabled', 409);
        }
        $codes = $this->newRecoveryCodes();
        $user->forceFill(['mfa_recovery_codes_encrypted' => json_encode(array_map([$this, 'hashCode'], $codes))])->save();
        $this->audit->log('mfa_recovery_codes_regenerated', 'users', $user->id, sensitive: true, userId: $user->id);

        return $codes;
    }

    public function remainingRecoveryCodes(User $user): int
    {
        return count(json_decode((string) $user->mfa_recovery_codes_encrypted, true) ?: []);
    }

    /**
     * Vérifie un code TOTP (sans rejeu) ou consomme un code de secours.
     * Renvoie true si le code est accepté ; l'état du compte est enregistré.
     */
    public function check(User $user, string $code): bool
    {
        $code = trim($code);
        if (preg_match('/^\d{6}$/', preg_replace('/\s+/', '', $code))) {
            $step = $user->mfa_secret_encrypted
                ? Totp::verify($user->mfa_secret_encrypted, $code, $user->mfa_last_used_step)
                : null;
            if ($step === null) {
                return false;
            }
            $user->forceFill(['mfa_last_used_step' => $step])->save();

            return true;
        }

        $hashes = json_decode((string) $user->mfa_recovery_codes_encrypted, true) ?: [];
        $hash = $this->hashCode($code);
        foreach ($hashes as $i => $candidate) {
            if (hash_equals($candidate, $hash)) {
                unset($hashes[$i]);
                $user->forceFill(['mfa_recovery_codes_encrypted' => json_encode(array_values($hashes))])->save();
                $this->audit->log('mfa_recovery_code_used', 'users', $user->id, sensitive: true, userId: $user->id);

                return true;
            }
        }

        return false;
    }

    private function clear(User $user): void
    {
        $user->forceFill([
            'mfa_enabled' => false,
            'mfa_secret_encrypted' => null,
            'mfa_recovery_codes_encrypted' => null,
            'mfa_confirmed_at' => null,
            'mfa_last_used_step' => null,
        ])->save();
    }

    private function assertPassword(User $user, string $password): void
    {
        if (! $user->password_hash || ! Hash::check($password, $user->password_hash)) {
            throw ApiException::make('invalid_password', 422, ['password' => [__('api.errors.invalid_password')]]);
        }
    }

    /** @return list<string> Codes de la forme XXXXX-XXXXX (lettres et chiffres non ambigus). */
    private function newRecoveryCodes(): array
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $codes = [];
        for ($i = 0; $i < config('sigrh.auth.mfa_recovery_codes'); $i++) {
            $raw = '';
            for ($j = 0; $j < 10; $j++) {
                $raw .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $codes[] = substr($raw, 0, 5).'-'.substr($raw, 5);
        }

        return $codes;
    }

    private function hashCode(string $code): string
    {
        return hash('sha256', Str::upper(preg_replace('/[^A-Za-z0-9]/', '', $code)));
    }
}
