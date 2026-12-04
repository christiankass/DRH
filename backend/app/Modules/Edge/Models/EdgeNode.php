<?php

namespace App\Modules\Edge\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Organization\Models\Site;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Serveur local (Edge) d'un site : collecte hors connexion et synchronisation avec le Cloud. */
class EdgeNode extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public const STATUSES = ['provisioning', 'active', 'disabled', 'retired'];

    protected $table = 'edge_nodes';

    protected $fillable = ['site_id', 'code', 'name', 'auth_key_fingerprint', 'status', 'software_version', 'last_seen_at', 'last_synced_until', 'expected_sync'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime', 'last_synced_until' => 'datetime', 'expected_sync' => 'boolean'];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }

    public function batches(): HasMany
    {
        return $this->hasMany(SyncBatch::class, 'edge_node_id');
    }
}
