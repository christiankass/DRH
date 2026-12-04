<?php

namespace App\Modules\Missions\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Rapport de mission. */
class MissionReport extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public $timestamps = false;

    protected $table = 'mission_reports';

    protected $fillable = ['mission_id', 'submitted_by_employee_id', 'summary', 'document_id', 'submitted_at', 'accepted_by', 'accepted_at'];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'accepted_at' => 'datetime'];
    }

    public function mission(): BelongsTo
    {
        return $this->belongsTo(Mission::class, 'mission_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'submitted_by_employee_id');
    }
}
