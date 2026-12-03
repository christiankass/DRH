<?php

namespace App\Modules\Career\Models;

use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Models\Department;
use App\Modules\Organization\Models\Position;
use App\Modules\Organization\Models\Site;
use App\Modules\Personnel\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Affectation historisée (RG005). */
class EmployeeAssignment extends Model
{
    use BelongsToOrganization, HasTranslations, HasUuids;

    protected $table = 'employee_assignments';

    protected $fillable = ['employee_id', 'department_id', 'position_id', 'site_id', 'supervisor_employee_id', 'function_title', 'is_primary', 'is_interim', 'start_date', 'end_date', 'career_event_id', 'status', 'created_by'];

    protected function casts(): array
    {
        return ['start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d', 'is_primary' => 'boolean', 'is_interim' => 'boolean', 'function_title' => I18nText::class];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'position_id');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'supervisor_employee_id');
    }
}
