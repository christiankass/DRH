<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Paiement d'une ligne de paie (un seul paiement actif par ligne). */
class PaymentRecord extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    protected $table = 'payment_records';

    protected $fillable = ['payment_batch_id', 'payroll_run_item_id', 'employee_payment_method_id', 'amount', 'currency', 'status', 'external_reference', 'failure_reason', 'paid_at'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'paid_at' => 'datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(PayrollRunItem::class, 'payroll_run_item_id');
    }
}
