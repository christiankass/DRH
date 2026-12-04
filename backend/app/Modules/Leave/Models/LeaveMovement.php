<?php

namespace App\Modules\Leave\Models;

use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Mouvement du registre des congés (ajout seul, RG013) : le solde en est toujours la somme. */
class LeaveMovement extends Model
{
    use BelongsToOrganization, HasUuids;

    public const UPDATED_AT = null;

    public const TYPES = ['grant', 'accrual', 'consumption', 'reversal', 'carry_over', 'expiry', 'adjustment'];

    protected $table = 'leave_balance_movements';

    protected $fillable = ['employee_id', 'leave_type_id', 'leave_year', 'movement_type', 'days', 'leave_request_id', 'effective_date', 'reason', 'created_by'];

    protected function casts(): array
    {
        return ['days' => 'float', 'effective_date' => 'date:Y-m-d', 'leave_year' => 'integer'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }
}
