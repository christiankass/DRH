<?php

namespace App\Modules\Personnel\Models;

use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Historique des statuts et situations administratives (sans chevauchement). */
class EmployeeStatusHistory extends Model
{
    use BelongsToOrganization, HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'employee_status_history';

    protected $fillable = ['employee_id', 'lifecycle_status', 'administrative_situation_id', 'start_date', 'end_date', 'reason', 'decision_reference', 'created_by'];

    protected function casts(): array
    {
        return ['start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d'];
    }
}
