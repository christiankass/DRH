<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Attribution d'un rôle avec un périmètre (institution, site, unité, soi-même) et des dates. */
class UserRoleAssignment extends Model
{
    use BelongsToOrganization, HasUuids;

    protected $fillable = ['user_id', 'role_id', 'scope_type', 'scope_id', 'valid_from', 'valid_to', 'granted_by'];

    protected function casts(): array
    {
        return ['valid_from' => 'date', 'valid_to' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}
