<?php

namespace App\Modules\Training\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Niveau de compétence évalué d'un agent (historique : une ligne par évaluation). */
class EmployeeCompetency extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public $timestamps = false;

    public const SOURCES = ['self', 'supervisor', 'training', 'certification', 'evaluation'];

    protected $table = 'employee_competencies';

    protected $fillable = ['employee_id', 'competency_id', 'level', 'source', 'assessed_at', 'assessed_by'];

    protected function casts(): array
    {
        return ['assessed_at' => 'date:Y-m-d', 'level' => 'integer'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function competency(): BelongsTo
    {
        return $this->belongsTo(Competency::class, 'competency_id');
    }
}
