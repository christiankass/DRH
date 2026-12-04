<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Dérogation justifiée à la synchronisation Edge avant clôture (RG016). */
class PayrollSyncWaiver extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public $timestamps = false;

    protected $table = 'payroll_sync_waivers';

    protected $fillable = ['payroll_period_id', 'edge_node_id', 'reason', 'approved_by', 'approved_at'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime'];
    }
}
