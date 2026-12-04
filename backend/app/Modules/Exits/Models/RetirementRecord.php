<?php

namespace App\Modules\Exits\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Dossier de mise à la retraite (pension). */
class RetirementRecord extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const UPDATED_AT = null;

    public const BASES = ['age', 'length_of_service', 'invalidity', 'early', 'other'];

    protected $table = 'retirement_records';

    protected $fillable = ['employee_exit_id', 'retirement_basis', 'pension_file_reference', 'pension_body', 'service_years', 'rights_computation', 'notes'];

    protected function casts(): array
    {
        return ['service_years' => 'float', 'rights_computation' => 'array'];
    }

    public function exit(): BelongsTo
    {
        return $this->belongsTo(EmployeeExit::class, 'employee_exit_id');
    }
}
