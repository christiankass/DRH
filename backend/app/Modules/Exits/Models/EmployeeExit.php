<?php

namespace App\Modules\Exits\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Départ définitif d'un agent (démission, fin de contrat, retraite, décès...). */
class EmployeeExit extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const TYPES = ['resignation', 'end_of_contract', 'dismissal', 'retirement', 'death', 'permanent_transfer', 'other'];

    public const STATUSES = ['initiated', 'validated', 'settled', 'archived', 'cancelled'];

    protected $table = 'employee_exits';

    protected $fillable = ['employee_id', 'exit_type', 'notice_date', 'effective_date', 'reason', 'decision_reference', 'decision_document_id', 'final_settlement_run_item_id', 'certificate_document_id', 'status', 'validated_by', 'validated_at', 'archived_at'];

    protected function casts(): array
    {
        return ['notice_date' => 'date:Y-m-d', 'effective_date' => 'date:Y-m-d', 'validated_at' => 'datetime', 'archived_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function retirement(): HasOne
    {
        return $this->hasOne(RetirementRecord::class, 'employee_exit_id');
    }
}
