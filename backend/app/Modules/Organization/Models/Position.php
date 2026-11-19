<?php

namespace App\Modules\Organization\Models;

use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Poste budgétaire rattaché à une unité (base des effectifs et des postes vacants). */
class Position extends Model
{
    use BelongsToOrganization, HasTranslations, HasUuids, SoftDeletes;

    protected $fillable = ['department_id', 'job_grade_id', 'code', 'title', 'description', 'is_unit_head', 'budgeted_headcount', 'status'];

    protected function casts(): array
    {
        return [
            'title' => I18nText::class, 'description' => I18nText::class,
            'is_unit_head' => 'boolean', 'budgeted_headcount' => 'integer',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(JobGrade::class, 'job_grade_id');
    }
}
