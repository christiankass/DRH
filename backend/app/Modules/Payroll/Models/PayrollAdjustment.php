<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Régularisation, rappel, avance ou retenue exceptionnelle (seule correction possible d'une paie clôturée). */
class PayrollAdjustment extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const TYPES = ['arrears', 'correction', 'recovery', 'exceptional_bonus', 'advance'];

    public const STATUSES = ['requested', 'approved', 'rejected', 'applied', 'cancelled'];

    protected $table = 'payroll_adjustments';

    protected $fillable = ['employee_id', 'payroll_component_id', 'origin_run_item_id', 'target_period_id', 'applied_run_item_id', 'adjustment_type', 'amount', 'currency', 'installments', 'reason', 'supporting_document_id', 'status', 'requested_by', 'approved_by', 'approved_at'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'installments' => 'integer', 'approved_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(PayrollComponent::class, 'payroll_component_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'target_period_id');
    }
}
