<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Grille salariale versionnée (D-PAIE-1) : fournie par l'institution, aucune valeur pré-remplie. */
class SalaryGrid extends Model
{
    use BelongsToOrganization, HasTranslations, HasUuids, StoresUtcTimestamps;

    public const STATUSES = ['draft', 'active', 'retired'];

    protected $table = 'salary_grids';

    protected $fillable = ['code', 'name', 'currency', 'legal_reference', 'valid_from', 'valid_to', 'status', 'approved_by', 'approved_at'];

    protected function casts(): array
    {
        return ['valid_from' => 'date:Y-m-d', 'valid_to' => 'date:Y-m-d', 'approved_at' => 'datetime', 'name' => I18nText::class];
    }

    public function scales(): HasMany
    {
        return $this->hasMany(SalaryScale::class, 'salary_grid_id');
    }
}
