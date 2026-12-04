<?php

namespace App\Modules\Discipline\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Models\ReferenceValue;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Décision (sanction) prise dans un dossier disciplinaire. */
class DisciplinaryDecision extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const UPDATED_AT = null;

    protected $table = 'disciplinary_decisions';

    protected $fillable = ['disciplinary_case_id', 'sanction_type_id', 'decision_reference', 'decision_date', 'authority', 'effective_from', 'effective_to', 'payroll_impact', 'decision_document_id', 'created_by'];

    protected function casts(): array
    {
        return ['decision_date' => 'date:Y-m-d', 'effective_from' => 'date:Y-m-d', 'effective_to' => 'date:Y-m-d', 'payroll_impact' => 'boolean'];
    }

    public function sanctionType(): BelongsTo
    {
        return $this->belongsTo(ReferenceValue::class, 'sanction_type_id');
    }
}
