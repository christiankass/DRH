<?php

namespace App\Modules\Training\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Certification, diplôme professionnel ou attestation d'un agent. */
class EmployeeCertification extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const UPDATED_AT = null;

    protected $table = 'employee_certifications';

    protected $fillable = ['employee_id', 'name', 'issuer', 'certificate_number', 'issued_on', 'expires_on', 'document_id', 'employee_training_id'];

    protected function casts(): array
    {
        return ['issued_on' => 'date:Y-m-d', 'expires_on' => 'date:Y-m-d'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
