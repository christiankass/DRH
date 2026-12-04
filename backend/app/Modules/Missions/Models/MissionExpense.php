<?php

namespace App\Modules\Missions\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Dépense de mission à justifier. */
class MissionExpense extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public $timestamps = false;

    public const CATEGORIES = ['transport', 'accommodation', 'meals', 'per_diem', 'communication', 'other'];

    public const STATUSES = ['submitted', 'accepted', 'rejected'];

    protected $table = 'mission_expenses';

    protected $fillable = ['mission_participant_id', 'expense_category', 'expense_date', 'amount', 'currency', 'description', 'receipt_document_id', 'status', 'reviewed_by'];

    protected function casts(): array
    {
        return ['expense_date' => 'date:Y-m-d', 'amount' => 'float'];
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(MissionParticipant::class, 'mission_participant_id');
    }
}
