<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\I18n\HasTranslations;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Validation d'une exécution à un niveau (journal en ajout seul). */
class PayrollApproval extends Model
{
    use BelongsToOrganization, HasTranslations, HasUuids, StoresUtcTimestamps;

    public $timestamps = false;

    protected $table = 'payroll_approvals';

    protected $fillable = ['payroll_run_id', 'approval_level', 'level_name', 'approver_user_id', 'decision', 'comment', 'totals_snapshot', 'decided_at'];

    protected function casts(): array
    {
        return ['totals_snapshot' => 'array', 'decided_at' => 'datetime', 'approval_level' => 'integer', 'level_name' => I18nText::class];
    }
}
