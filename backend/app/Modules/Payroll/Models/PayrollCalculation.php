<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Ligne de calcul d'un bulletin, avec la version de règle utilisée et sa copie. */
class PayrollCalculation extends Model
{
    use BelongsToOrganization, HasTranslations, HasUuids, StoresUtcTimestamps;

    public $timestamps = false;

    protected $table = 'payroll_calculations';

    protected $fillable = ['payroll_run_item_id', 'payroll_component_id', 'payroll_rule_id', 'employee_compensation_id', 'payroll_adjustment_id', 'calculation_sequence', 'component_code', 'component_type', 'label', 'base_amount', 'rate', 'quantity', 'amount', 'currency', 'original_amount', 'original_currency', 'currency_rate_id', 'rule_snapshot', 'details'];

    protected function casts(): array
    {
        return ['base_amount' => 'float', 'rate' => 'float', 'quantity' => 'float', 'amount' => 'float', 'original_amount' => 'float', 'rule_snapshot' => 'array', 'details' => 'array', 'calculation_sequence' => 'integer', 'label' => I18nText::class];
    }
}
