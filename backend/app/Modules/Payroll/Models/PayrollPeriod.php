<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Période de paie : ouverte, verrouillée, clôturée. */
class PayrollPeriod extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const STATUSES = ['open', 'locked', 'closed'];

    protected $table = 'payroll_periods';

    protected $fillable = ['code', 'frequency', 'period_start', 'period_end', 'payment_date', 'attendance_cutoff_date', 'status', 'closed_by', 'closed_at'];

    protected function casts(): array
    {
        return ['period_start' => 'date:Y-m-d', 'period_end' => 'date:Y-m-d', 'payment_date' => 'date:Y-m-d', 'attendance_cutoff_date' => 'date:Y-m-d', 'closed_at' => 'datetime'];
    }
}
