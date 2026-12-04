<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Lot de paiement issu d'une paie approuvée. */
class PaymentBatch extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const STATUSES = ['prepared', 'approved', 'sent', 'confirmed', 'partially_failed', 'failed', 'cancelled'];

    protected $table = 'payment_batches';

    protected $fillable = ['payroll_run_id', 'batch_number', 'method', 'provider_name', 'currency', 'total_amount', 'record_count', 'file_document_id', 'file_checksum', 'status', 'prepared_by', 'approved_by', 'sent_at', 'confirmed_at'];

    protected function casts(): array
    {
        return ['total_amount' => 'float', 'record_count' => 'integer', 'sent_at' => 'datetime', 'confirmed_at' => 'datetime'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function records(): HasMany
    {
        return $this->hasMany(PaymentRecord::class, 'payment_batch_id');
    }
}
