<?php

namespace App\Modules\Personnel\Models;

use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Coordonnées de l'agent et personnes à contacter en cas d'urgence. */
class EmployeeContact extends Model
{
    use BelongsToOrganization, HasUuids;

    public const TYPES = ['phone', 'email', 'address', 'emergency_contact'];

    protected $fillable = ['employee_id', 'contact_type', 'label', 'value', 'contact_name', 'relationship', 'is_primary'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }
}
