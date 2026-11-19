<?php

namespace App\Modules\Identity\Models;

use App\Models\User;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Rattachement d'un compte à une institution. */
class UserOrganization extends Model
{
    use BelongsToOrganization, HasUuids;

    protected $fillable = ['user_id', 'employee_id', 'is_default', 'status', 'valid_from', 'valid_to', 'granted_by'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'valid_from' => 'date', 'valid_to' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
