<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Mode de paiement de l'agent ; numéro de compte chiffré, seuls les 4 derniers caractères sont lisibles. */
class EmployeePaymentMethod extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const METHODS = ['bank_transfer', 'mobile_money', 'cash', 'cheque'];

    protected $table = 'employee_payment_methods';

    protected $fillable = ['employee_id', 'method', 'provider_name', 'account_holder_name', 'account_number_encrypted', 'account_number_last4', 'currency', 'is_default', 'valid_from', 'valid_to', 'verified_by', 'verified_at'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'valid_from' => 'date:Y-m-d', 'valid_to' => 'date:Y-m-d', 'verified_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
