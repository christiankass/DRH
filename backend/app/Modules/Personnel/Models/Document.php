<?php

namespace App\Modules\Personnel\Models;

use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Métadonnées d'un fichier stocké (S3) : versionné, archivable, à accès contrôlé. */
class Document extends Model
{
    use BelongsToOrganization, HasUuids;

    public const STATUSES = ['active', 'superseded', 'archived'];

    protected $fillable = ['document_type_id', 'employee_id', 'owner_type', 'owner_id', 'title', 'language', 'storage_disk', 'storage_key',
        'original_filename', 'mime_type', 'size_bytes', 'checksum_sha256', 'version', 'previous_version_id', 'issued_on', 'expires_on',
        'confidentiality', 'is_visible_to_employee', 'status', 'archived_at', 'uploaded_by'];

    protected function casts(): array
    {
        return ['issued_on' => 'date:Y-m-d', 'expires_on' => 'date:Y-m-d', 'is_visible_to_employee' => 'boolean',
            'size_bytes' => 'integer', 'version' => 'integer', 'archived_at' => 'datetime'];
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class, 'document_type_id')->withoutGlobalScopes();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
