<?php

namespace App\Modules\Discipline\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Dossier disciplinaire (accès strictement contrôlé). */
class DisciplinaryCase extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const TYPES = ['warning', 'observation', 'procedure'];

    public const STATUSES = ['open', 'hearing', 'deliberation', 'decided', 'appealed', 'closed', 'dismissed'];

    protected $table = 'disciplinary_cases';

    protected $fillable = ['employee_id', 'case_number', 'case_type', 'facts', 'facts_date', 'opened_at', 'reported_by', 'status', 'hearing_date', 'employee_defense', 'closed_at'];

    protected function casts(): array
    {
        return ['facts_date' => 'date:Y-m-d', 'opened_at' => 'date:Y-m-d', 'hearing_date' => 'date:Y-m-d', 'closed_at' => 'date:Y-m-d'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function decisions(): HasMany
    {
        return $this->hasMany(DisciplinaryDecision::class, 'disciplinary_case_id');
    }
}
