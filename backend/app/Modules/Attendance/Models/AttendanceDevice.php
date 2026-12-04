<?php

namespace App\Modules\Attendance\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Models\Site;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Terminal de pointage. Aucun gabarit biométrique n'est stocké. */
class AttendanceDevice extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const METHODS = ['fingerprint', 'face', 'rfid', 'nfc', 'pin', 'multi'];

    public const STATUSES = ['active', 'maintenance', 'disabled', 'retired'];

    protected $table = 'attendance_devices';

    protected $fillable = ['site_id', 'edge_node_id', 'code', 'vendor', 'model', 'serial_number', 'capture_method', 'protocol', 'timezone', 'status', 'last_event_at'];

    protected function casts(): array
    {
        return ['last_event_at' => 'datetime'];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }
}
