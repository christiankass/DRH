<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Exécution de paie d'une période (draft, calculated, under_review, approved, closed). */
class PayrollRun extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const TYPES = ['regular', 'supplementary', 'regularization', 'final_settlement', 'simulation'];

    public const STATUSES = ['draft', 'calculating', 'calculated', 'under_review', 'approved', 'closed', 'cancelled'];

    protected $table = 'payroll_runs';

    protected $fillable = ['payroll_period_id', 'run_number', 'run_type', 'scope', 'status', 'prepared_by', 'calculated_at', 'approved_by', 'approved_at', 'closed_by', 'closed_at', 'parameters_snapshot', 'inputs_checksum', 'employee_count', 'total_gross', 'total_net', 'total_employer_cost', 'currency', 'notes'];

    protected function casts(): array
    {
        return ['scope' => 'array', 'parameters_snapshot' => 'array', 'calculated_at' => 'datetime', 'approved_at' => 'datetime', 'closed_at' => 'datetime', 'total_gross' => 'float', 'total_net' => 'float', 'total_employer_cost' => 'float', 'employee_count' => 'integer', 'run_number' => 'integer'];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollRunItem::class, 'payroll_run_id');
    }
}
