<?php

namespace App\Models;

use App\Modules\Identity\Models\UserOrganization;
use App\Modules\Identity\Models\UserRoleAssignment;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Compte de connexion (table users). Un compte peut être rattaché à plusieurs institutions.
 *
 * @property string $id
 * @property string $email
 * @property string $display_name
 * @property string $locale
 * @property string $status
 * @property bool $is_platform_admin
 * @property bool $mfa_enabled
 * @property ?string $mfa_secret_encrypted
 * @property ?string $mfa_recovery_codes_encrypted
 */
class User extends Authenticatable implements HasLocalePreference
{
    use HasApiTokens, HasUuids, Notifiable, SoftDeletes;

    protected $fillable = ['email', 'username', 'display_name', 'locale', 'timezone'];

    protected $hidden = ['password_hash', 'remember_token', 'mfa_secret_encrypted', 'mfa_recovery_codes_encrypted'];

    protected function casts(): array
    {
        return [
            'is_platform_admin' => 'boolean',
            'mfa_enabled' => 'boolean',
            'mfa_secret_encrypted' => 'encrypted',
            'mfa_recovery_codes_encrypted' => 'encrypted',
            'failed_login_count' => 'integer',
            'password_changed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'mfa_confirmed_at' => 'datetime',
            'mfa_last_used_step' => 'integer',
        ];
    }

    /** Le mot de passe haché est stocké dans password_hash (schéma SIGRH). */
    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public function isActive(): bool
    {
        return $this->status === 'active' && $this->deleted_at === null;
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(UserOrganization::class);
    }

    public function roleAssignments(): HasMany
    {
        return $this->hasMany(UserRoleAssignment::class);
    }

    /** Langue pour les notifications (FR/EN). */
    public function preferredLocale(): string
    {
        return $this->locale ?? config('sigrh.default_locale');
    }
}
