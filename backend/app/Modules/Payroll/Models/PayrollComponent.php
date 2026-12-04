<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Rubrique de paie (QUOI) ; son calcul est décrit par des règles versionnées. */
class PayrollComponent extends Model
{
    use BelongsToOrganization, HasTranslations, HasUuids, StoresUtcTimestamps;

    public const TYPES = ['base_salary', 'bonus', 'allowance', 'benefit_in_kind', 'deduction', 'employee_contribution', 'employer_contribution', 'tax', 'advance_recovery', 'informational'];

    public const SECTIONS = ['earnings', 'deductions', 'employer', 'info'];

    protected $table = 'payroll_components';

    protected $fillable = ['code', 'name', 'component_type', 'is_taxable', 'is_contributory', 'is_recurring', 'affects_net', 'display_order', 'payslip_section', 'accounting_code', 'is_active'];

    protected function casts(): array
    {
        return ['is_taxable' => 'boolean', 'is_contributory' => 'boolean', 'is_recurring' => 'boolean', 'affects_net' => 'boolean', 'is_active' => 'boolean', 'display_order' => 'integer', 'name' => I18nText::class];
    }
}
