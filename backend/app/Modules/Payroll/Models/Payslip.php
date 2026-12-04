<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Bulletin de paie émis à la clôture, dans une langue. */
class Payslip extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public $timestamps = false;

    protected $table = 'payslips';

    protected $fillable = ['payroll_run_item_id', 'payslip_number', 'language', 'document_id', 'issued_at', 'is_published_to_employee'];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'is_published_to_employee' => 'boolean'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(PayrollRunItem::class, 'payroll_run_item_id');
    }
}
