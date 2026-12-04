<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Élément de rémunération ou avantage individuel (M10), validé par une autre personne que son auteur. */
class EmployeeCompensation extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const SOURCES = ['contract', 'decision', 'grid', 'mission', 'manual', 'import'];

    public const STATUSES = ['pending', 'active', 'ended', 'cancelled'];

    protected $table = 'employee_compensations';

    protected $fillable = ['employee_id', 'employment_contract_id', 'payroll_component_id', 'amount', 'rate', 'quantity', 'currency', 'start_date', 'end_date', 'source', 'decision_reference', 'status', 'created_by', 'approved_by', 'approved_at'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'rate' => 'float', 'quantity' => 'float', 'start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d', 'approved_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(PayrollComponent::class, 'payroll_component_id');
    }
}
