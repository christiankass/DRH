<?php

namespace App\Modules\Missions\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Models\Department;
use App\Modules\Organization\Models\Province;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Ordre de mission (mission de service, déploiement d'urgence). */
class Mission extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const TYPES = ['domestic', 'international', 'emergency_deployment'];

    public const STATUSES = ['draft', 'submitted', 'approved', 'rejected', 'in_progress', 'completed', 'closed', 'cancelled'];

    protected $table = 'missions';

    protected $fillable = ['reference_number', 'purpose', 'mission_type', 'destination_province_id', 'destination_text', 'departure_date', 'return_date', 'transport_mode', 'funding_source', 'budget_line', 'requesting_department_id', 'status', 'order_document_id', 'requested_by', 'approved_by', 'approved_at'];

    protected function casts(): array
    {
        return ['departure_date' => 'date:Y-m-d', 'return_date' => 'date:Y-m-d', 'approved_at' => 'datetime'];
    }

    public function participants(): HasMany
    {
        return $this->hasMany(MissionParticipant::class, 'mission_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(MissionReport::class, 'mission_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'requesting_department_id');
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class, 'destination_province_id');
    }
}
