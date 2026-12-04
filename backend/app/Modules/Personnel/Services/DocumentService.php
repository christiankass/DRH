<?php

namespace App\Modules\Personnel\Services;

use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Personnel\Models\Document;
use App\Modules\Personnel\Models\DocumentType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Gestion documentaire (M16) : le fichier va dans le stockage objet privé (S3/SeaweedFS), la base
 * ne garde que ses métadonnées, son empreinte et ses versions. Un document n'est jamais écrasé :
 * une nouvelle version remplace la précédente, qui passe au statut « superseded ».
 */
class DocumentService
{
    public function __construct(private readonly TenantContext $tenant) {}

    public static function disk(): string
    {
        return config('sigrh.documents.disk');
    }

    /** Enregistre un fichier et ses métadonnées ; $previous = version remplacée. */
    public function store(UploadedFile $file, array $meta, ?Document $previous = null): Document
    {
        $type = DocumentType::query()->findOrFail($meta['document_type_id'] ?? $previous?->document_type_id);
        $org = $this->tenant->organizationId();
        $id = (string) Str::uuid7();
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'bin');
        $key = sprintf('%s/%s/%s.%s', $org, now()->format('Y/m'), $id, $extension);
        $checksum = hash_file('sha256', $file->getRealPath());

        if (! Storage::disk(self::disk())->putFileAs(dirname($key), $file, basename($key))) {
            throw ApiException::make('storage_unavailable', 503);
        }

        try {
            return DB::transaction(function () use ($id, $file, $meta, $previous, $type, $key, $checksum) {
                if ($previous) {
                    $previous->update(['status' => 'superseded']);
                }

                $document = (new Document)->forceFill([
                    'id' => $id,
                    'document_type_id' => $type->id,
                    'employee_id' => $previous?->employee_id ?? ($meta['employee_id'] ?? null),
                    'owner_type' => $previous?->owner_type ?? ($meta['owner_type'] ?? null),
                    'owner_id' => $previous?->owner_id ?? ($meta['owner_id'] ?? null),
                    'title' => $meta['title'] ?? $previous?->title ?? $file->getClientOriginalName(),
                    'language' => $meta['language'] ?? $previous?->language,
                    'storage_disk' => self::disk(),
                    'storage_key' => $key,
                    'original_filename' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                    'size_bytes' => $file->getSize(),
                    'checksum_sha256' => $checksum,
                    'version' => $previous ? $previous->version + 1 : 1,
                    'previous_version_id' => $previous?->id,
                    'issued_on' => $meta['issued_on'] ?? null,
                    'expires_on' => $meta['expires_on'] ?? null,
                    'confidentiality' => $meta['confidentiality'] ?? $previous?->confidentiality ?? $type->confidentiality,
                    'is_visible_to_employee' => (bool) ($meta['is_visible_to_employee'] ?? $previous?->is_visible_to_employee ?? false),
                    'status' => 'active',
                    'uploaded_by' => $this->tenant->userId(),
                ]);
                $document->save();

                return $document;
            });
        } catch (\Throwable $e) {
            Storage::disk(self::disk())->delete($key);
            throw $e;
        }
    }

    /**
     * Stocke un document généré par l'application (attestation, décision, bulletin...).
     * Le type est retrouvé par son code (national ou propre à l'institution), créé au besoin.
     */
    public function storeGenerated(string $content, string $filename, string $mime, string $typeCode, string $category, array $meta): Document
    {
        $type = DocumentType::query()->where('code', $typeCode)->orderByRaw('organization_id IS NULL')->first()
            ?? DocumentType::create(['code' => $typeCode, 'name' => ['fr' => $meta['type_name_fr'] ?? $typeCode, 'en' => $meta['type_name_en'] ?? $typeCode],
                'category' => $category, 'confidentiality' => $meta['confidentiality'] ?? 'internal']);
        $tmp = tempnam(sys_get_temp_dir(), 'sigrh');
        file_put_contents($tmp, $content);
        try {
            return $this->store(new UploadedFile($tmp, $filename, $mime, null, true), ['document_type_id' => $type->id] + $meta);
        } finally {
            @unlink($tmp);
        }
    }

    /** Droit de lecture d'un document selon sa confidentialité (RG010, RG017). */
    public function canRead(Document $document, bool $self = false): bool
    {
        if ($self) {
            return $document->is_visible_to_employee && $document->status !== 'archived';
        }
        if (! Gate::allows('documents.view') && ! $this->ownerPermission($document)) {
            return false;
        }

        return in_array($document->confidentiality, ['public', 'internal'], true) || Gate::allows('employees.view_sensitive');
    }

    /** Documents rattachés à un objet métier sensible (bulletin, discipline) : permission du module. */
    private function ownerPermission(Document $document): bool
    {
        return match ($document->owner_type) {
            'payslip', 'payroll_run' => Gate::allows('payroll.view'),
            'disciplinary_case' => Gate::allows('discipline.view'),
            'mission' => Gate::allows('missions.view'),
            default => false,
        };
    }

    public function readStream(Document $document)
    {
        $stream = Storage::disk($document->storage_disk)->readStream($document->storage_key);
        if (! $stream) {
            throw ApiException::make('storage_unavailable', 503);
        }

        return $stream;
    }
}
