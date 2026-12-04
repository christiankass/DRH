<?php

namespace App\Modules\Attendance\Models;

use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Membre d'une équipe sur une période, avec sa disponibilité. */
class TeamMember extends Model
{
    use BelongsToOrganization, HasUuids;

    public $timestamps = false;

    public const AVAILABILITY = ['available', 'on_call', 'unavailable', 'deployed'];

    protected $table = 'team_members';

    protected $fillable = ['team_id', 'employee_id', 'team_role', 'start_date', 'end_date', 'availability'];

    protected function casts(): array
    {
        return ['start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d'];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
