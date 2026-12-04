<?php

namespace App\Modules\Missions\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Agent participant à une mission, avec indemnités et avance. */
class MissionParticipant extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public $timestamps = false;

    public const SETTLEMENT = ['pending', 'justified', 'settled', 'refund_due'];

    protected $table = 'mission_participants';

    protected $fillable = ['mission_id', 'employee_id', 'role', 'daily_allowance', 'allowance_days', 'currency', 'advance_amount', 'advance_paid_at', 'settlement_status'];

    protected function casts(): array
    {
        return ['daily_allowance' => 'float', 'allowance_days' => 'float', 'advance_amount' => 'float', 'advance_paid_at' => 'datetime'];
    }

    public function mission(): BelongsTo
    {
        return $this->belongsTo(Mission::class, 'mission_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(MissionExpense::class, 'mission_participant_id');
    }
}
