<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Models\JobGrade;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Montant de base par grade et échelon dans une grille. */
class SalaryScale extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public $timestamps = false;

    protected $table = 'salary_scales';

    protected $fillable = ['salary_grid_id', 'job_grade_id', 'step', 'base_amount'];

    protected function casts(): array
    {
        return ['base_amount' => 'float', 'step' => 'integer'];
    }

    public function grid(): BelongsTo
    {
        return $this->belongsTo(SalaryGrid::class, 'salary_grid_id');
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(JobGrade::class, 'job_grade_id');
    }
}
