<?php

namespace App\Modules\Discipline\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Models\ReferenceValue;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Distinction ou décoration attribuée à un agent. */
class Award extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const UPDATED_AT = null;

    protected $table = 'awards';

    protected $fillable = ['employee_id', 'award_type_id', 'award_date', 'reason', 'authority', 'decision_document_id'];

    protected function casts(): array
    {
        return ['award_date' => 'date:Y-m-d'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function awardType(): BelongsTo
    {
        return $this->belongsTo(ReferenceValue::class, 'award_type_id');
    }
}
