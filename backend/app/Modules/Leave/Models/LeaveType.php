<?php

namespace App\Modules\Leave\Models;

use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Workflow\Models\WorkflowDefinition;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Type de congé ou de permission (D-CONG-1) : droits et règles fixés par l'institution, aucune valeur par défaut. */
class LeaveType extends Model
{
    use BelongsToOrganization, HasTranslations, HasUuids;

    public const CATEGORIES = ['annual', 'circumstantial', 'maternity', 'paternity', 'sick', 'exceptional_permission', 'authorized_absence', 'unpaid', 'other'];

    public const ACCRUAL = ['none', 'annual_grant', 'monthly_accrual', 'per_event', 'manual'];

    public const COUNT = ['working_days', 'calendar_days', 'hours'];

    protected $table = 'leave_types';

    protected $fillable = ['code', 'name', 'category', 'is_paid', 'tracks_balance', 'accrual_method', 'entitlement_days', 'day_count_method', 'max_carry_over_days', 'max_consecutive_days', 'min_service_months', 'eligible_sex', 'requires_document', 'allows_half_day', 'workflow_definition_id', 'valid_from', 'valid_to', 'is_active'];

    protected function casts(): array
    {
        return ['is_paid' => 'boolean', 'tracks_balance' => 'boolean', 'requires_document' => 'boolean', 'allows_half_day' => 'boolean', 'is_active' => 'boolean', 'entitlement_days' => 'float', 'max_carry_over_days' => 'float', 'max_consecutive_days' => 'float', 'valid_from' => 'date:Y-m-d', 'valid_to' => 'date:Y-m-d', 'name' => I18nText::class];
    }

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(WorkflowDefinition::class, 'workflow_definition_id');
    }
}
