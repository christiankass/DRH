<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Identity\Notifications\InvitationNotification;
use App\Modules\Identity\Notifications\ResetPasswordNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Mots de passe : oubli (lien par e-mail), réinitialisation, changement par le titulaire et
 * invitation d'un compte créé par un administrateur.
 *
 * Les liens sont à usage unique ; seule l'empreinte SHA-256 du jeton est stockée
 * (user_action_tokens). Une réinitialisation révoque toutes les sessions du compte.
 */
class PasswordService
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly AuditLogger $audit,
    ) {}

    /** Règle de robustesse commune (paramétrable : sigrh.auth.password_min_length). */
    public static function rule(): Password
    {
        return Password::min(config('sigrh.auth.password_min_length'))->letters()->mixedCase()->numbers();
    }

    /**
     * Mot de passe oublié. La réponse est identique que le compte existe ou non (pas
     * d'énumération des comptes) ; l'e-mail n'est envoyé qu'à un compte actif ou verrouillé.
     */
    public function sendResetLink(string $email): void
    {
        $row = DB::selectOne('select * from app_find_user_for_login(?)', [$email]);
        if ($row === null || ! in_array($row->status, ['active', 'locked'], true)) {
            return;
        }

        $this->tenant->setUser($row->id);
        $user = User::findOrFail($row->id);
        $token = $this->createToken($user, 'password_reset', config('sigrh.auth.password_reset_ttl_minutes'));
        $user->notify(new ResetPasswordNotification($token, $user->email));
        $this->audit->log('password_reset_requested', 'users', $user->id, userId: $user->id);
        $this->tenant->setUser(null);
    }

    /**
     * Invitation d'un nouveau compte (statut « invited ») : premier mot de passe par lien.
     *
     * @param  array{fr?: string, en?: string}  $organizationName  traduit dans la langue du destinataire
     */
    public function sendInvitation(User $user, array $organizationName): void
    {
        $token = $this->createToken($user, 'invitation', config('sigrh.auth.invitation_ttl_minutes'), $this->tenant->organizationId());
        $user->notify(new InvitationNotification($token, $user->email, $organizationName));
        $this->audit->log('invitation_sent', 'users', $user->id);
    }

    /** Vérifie un lien sans le consommer (affichage du formulaire). */
    public function inspect(string $token): ?object
    {
        return DB::selectOne('select * from app_find_action_token(?, ?)', [hash('sha256', $token), '{password_reset,invitation}']);
    }

    /** Nouveau mot de passe à partir d'un lien reçu par e-mail. */
    public function reset(string $email, string $token, string $password): User
    {
        $found = $this->inspect($token);
        if ($found === null || mb_strtolower($found->email) !== mb_strtolower(trim($email))) {
            throw ApiException::make('invalid_reset_token', 422, ['token' => [__('api.errors.invalid_reset_token')]]);
        }

        $this->tenant->setUser($found->user_id);
        $user = User::findOrFail($found->user_id);
        if ($user->status === 'disabled') {
            throw ApiException::make('account_disabled', 403);
        }

        DB::transaction(function () use ($user, $password, $found) {
            DB::table('user_action_tokens')->where('id', $found->token_id)->update(['used_at' => now()]);
            DB::table('user_action_tokens')->where('user_id', $user->id)->whereNull('used_at')->update(['used_at' => now()]);
            $user->forceFill([
                'password_hash' => Hash::make($password),
                'password_changed_at' => now(),
                'failed_login_count' => 0,
                // La maîtrise de la boîte e-mail prouve l'identité : verrou levé, invitation acceptée.
                'status' => 'active',
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();
            $user->tokens()->delete();
        });

        $this->audit->log($found->purpose === 'invitation' ? 'invitation_accepted' : 'password_reset', 'users', $user->id, sensitive: true, userId: $user->id);
        $this->tenant->setUser(null);

        return $user;
    }

    /** Changement par le titulaire connecté : les autres sessions sont fermées. */
    public function change(User $user, string $current, string $new): void
    {
        if (! $user->password_hash || ! Hash::check($current, $user->password_hash)) {
            throw ApiException::make('invalid_password', 422, ['current_password' => [__('api.errors.invalid_password')]]);
        }
        if (Hash::check($new, $user->password_hash)) {
            throw ApiException::make('password_reused', 422, ['password' => [__('api.errors.password_reused')]]);
        }
        $user->forceFill(['password_hash' => Hash::make($new), 'password_changed_at' => now()])->save();
        $user->tokens()->where('id', '!=', $user->currentAccessToken()?->getKey())->delete();
        $this->audit->log('password_changed', 'users', $user->id, sensitive: true, userId: $user->id);
    }

    private function createToken(User $user, string $purpose, int $ttlMinutes, ?string $organizationId = null): string
    {
        $token = Str::random(64);
        DB::table('user_action_tokens')->insert([
            'user_id' => $user->id,
            'purpose' => $purpose,
            'token_hash' => hash('sha256', $token),
            'organization_id' => $organizationId,
            'created_by' => $this->tenant->userId() !== $user->id ? $this->tenant->userId() : null,
            'expires_at' => now()->addMinutes($ttlMinutes),
        ]);

        return $token;
    }
}
