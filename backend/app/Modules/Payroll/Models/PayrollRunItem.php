<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Résultat de paie d'un agent dans une exécution (futur bulletin). */
class PayrollRunItem extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    protected $table = 'payroll_run_items';

    protected $fillable = ['payroll_run_id', 'payroll_period_id', 'run_type', 'employee_id', 'employment_contract_id', 'currency', 'gross_amount', 'total_deductions', 'total_employee_contributions', 'total_taxes', 'net_amount', 'total_employer_contributions', 'worked_days', 'previous_net_amount', 'anomaly_flags', 'status'];

    protected function casts(): array
    {
        return ['gross_amount' => 'float', 'total_deductions' => 'float', 'total_employee_contributions' => 'float', 'total_taxes' => 'float', 'net_amount' => 'float', 'total_employer_contributions' => 'float', 'worked_days' => 'float', 'previous_net_amount' => 'float', 'anomaly_flags' => 'array'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollCalculation::class, 'payroll_run_item_id');
    }
}
