<?php

namespace App\Modules\Edge\Models;

use App\Modules\Core\Database\StoresUtcTimestamps;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lot de synchronisation envoyé par un serveur Edge (identifiant fourni par l'Edge : un renvoi est reconnu). */
class SyncBatch extends Model
{
    use BelongsToOrganization, HasUuids, StoresUtcTimestamps;

    public $timestamps = false;

    public const STATUSES = ['received', 'processing', 'acknowledged', 'partially_rejected', 'failed'];

    protected $table = 'sync_batches';

    protected $fillable = ['id', 'edge_node_id', 'direction', 'payload_type', 'first_sequence', 'last_sequence', 'covers_until', 'item_count', 'accepted_count', 'duplicate_count', 'rejected_count', 'status', 'error_details', 'payload_checksum', 'received_at', 'acknowledged_at'];

    protected function casts(): array
    {
        return ['covers_until' => 'datetime', 'received_at' => 'datetime', 'acknowledged_at' => 'datetime', 'error_details' => 'array', 'item_count' => 'integer', 'accepted_count' => 'integer', 'duplicate_count' => 'integer', 'rejected_count' => 'integer'];
    }

    public function node(): BelongsTo
    {
        return $this->belongsTo(EdgeNode::class, 'edge_node_id');
    }
}
