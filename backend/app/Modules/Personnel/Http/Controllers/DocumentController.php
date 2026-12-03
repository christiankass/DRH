<?php

namespace App\Modules\Personnel\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Exceptions\ApiException;
use App\Modules\Core\I18n\I18nText;
use App\Modules\Personnel\Models\Document;
use App\Modules\Personnel\Models\DocumentType;
use App\Modules\Personnel\Services\DocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M16 Gestion documentaire : dépôt, recherche, téléchargement, nouvelle version, archivage,
 * alertes d'expiration et pièces obligatoires manquantes. Contrôle d'accès par confidentialité.
 */
class DocumentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('documents.view');
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'employee_id' => ['nullable', 'uuid'],
            'document_type_id' => ['nullable', 'uuid'],
            'category' => ['nullable', Rule::in(DocumentType::CATEGORIES)],
            'status' => ['nullable', Rule::in(Document::STATUSES)],
            'expiring' => ['nullable', 'boolean'],
            'owner_type' => ['nullable', 'string', 'max:60'],
            'owner_id' => ['nullable', 'uuid'],
        ]);
        $sensitive = Gate::allows('employees.view_sensitive');
        $query = Document::query()->with(['type', 'employee.person'])
            ->when(! $sensitive, fn ($q) => $q->whereIn('confidentiality', ['public', 'internal']))
            ->when($request->query('q'), function ($q, $term) {
                $like = '%'.mb_strtolower($term).'%';
                $q->where(fn ($w) => $w->whereRaw('lower(title) like ?', [$like])->orWhereRaw('lower(original_filename) like ?', [$like]));
            })
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->when($request->query('document_type_id'), fn ($q, $id) => $q->where('document_type_id', $id))
            ->when($request->query('category'), fn ($q, $c) => $q->whereHas('type', fn ($t) => $t->where('category', $c)))
            ->when($request->query('owner_type'), fn ($q, $t) => $q->where('owner_type', $t))
            ->when($request->query('owner_id'), fn ($q, $id) => $q->where('owner_id', $id))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s), fn ($q) => $q->where('status', 'active'))
            ->when($request->boolean('expiring'), fn ($q) => $q->whereNotNull('expires_on')
                ->where('expires_on', '<=', now()->addDays(config('sigrh.documents.expiry_warning_days'))->toDateString())
                ->orderBy('expires_on'))
            ->orderByDesc('created_at');
        $perPage = min(max((int) $request->query('per_page', 50), 1), 500);
        $page = $query->paginate($perPage);

        return response()->json([
            'data' => $page->getCollection()->map(fn ($d) => $this->present($d))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function show(string $id, DocumentService $service): JsonResponse
    {
        $document = $this->find($id);
        $this->ensureReadable($document, $service);
        $versions = [];
        $cursor = $document;
        while ($cursor->previous_version_id && count($versions) < 50) {
            $cursor = Document::query()->find($cursor->previous_version_id);
            if (! $cursor) {
                break;
            }
            $versions[] = $this->present($cursor);
        }

        return response()->json(['data' => $this->present($document) + ['previous_versions' => $versions]]);
    }

    public function store(Request $request, DocumentService $service): JsonResponse
    {
        $this->authorize('documents.manage');
        $data = $request->validate($this->rules());
        $this->ensureConfidentialityAllowed($data['confidentiality'] ?? null);
        $document = $service->store($request->file('file'), $data);
        $this->audit()->log('create', 'documents', $document->id);

        return response()->json(['data' => $this->present($document->fresh(['type', 'employee.person']))], 201);
    }

    /** Nouvelle version : le document courant passe au statut « superseded ». */
    public function newVersion(Request $request, string $id, DocumentService $service): JsonResponse
    {
        $this->authorize('documents.manage');
        $previous = $this->find($id);
        $this->ensureReadable($previous, $service);
        if ($previous->status !== 'active') {
            throw ApiException::make('document_not_active', 409);
        }
        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.config('sigrh.documents.max_kb'), 'extensions:'.implode(',', config('sigrh.documents.extensions'))],
            'title' => ['nullable', 'string', 'max:255'],
            'issued_on' => ['nullable', 'date'],
            'expires_on' => ['nullable', 'date', 'after_or_equal:issued_on'],
        ]);
        $document = $service->store($request->file('file'), $data, $previous);
        $this->audit()->log('update', 'documents', $document->id, newValues: ['previous_version_id' => $previous->id]);

        return response()->json(['data' => $this->present($document->fresh(['type', 'employee.person']))], 201);
    }

    public function update(Request $request, string $id, DocumentService $service): JsonResponse
    {
        $this->authorize('documents.manage');
        $document = $this->find($id);
        $this->ensureReadable($document, $service);
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'issued_on' => ['sometimes', 'nullable', 'date'],
            'expires_on' => ['sometimes', 'nullable', 'date'],
            'confidentiality' => ['sometimes', Rule::in(DocumentType::CONFIDENTIALITY)],
            'is_visible_to_employee' => ['sometimes', 'boolean'],
            'language' => ['sometimes', 'nullable', Rule::in(config('sigrh.locales'))],
        ]);
        $this->ensureConfidentialityAllowed($data['confidentiality'] ?? null);
        $document->fill($data)->save();

        return response()->json(['data' => $this->present($document->fresh(['type', 'employee.person']))]);
    }

    /** Archivage électronique : le document reste consultable (RG009) mais sort des listes courantes. */
    public function archive(string $id, DocumentService $service): JsonResponse
    {
        $this->authorize('documents.manage');
        $document = $this->find($id);
        $this->ensureReadable($document, $service);
        $document->update(['status' => 'archived', 'archived_at' => now()]);
        $this->audit()->log('update', 'documents', $document->id, newValues: ['status' => 'archived']);

        return response()->json(['data' => $this->present($document->fresh(['type', 'employee.person']))]);
    }

    public function download(string $id, DocumentService $service): StreamedResponse
    {
        $document = $this->find($id);
        $this->ensureReadable($document, $service);

        return $this->stream($document, $service);
    }

    /** Pièces obligatoires manquantes ou expirées, par agent (alertes M16). */
    public function missing(Request $request): JsonResponse
    {
        $this->authorize('documents.view');
        $rows = DB::table('v_missing_required_documents as m')
            ->join('employees as e', 'e.id', '=', 'm.employee_id')
            ->join('people as p', 'p.id', '=', 'e.person_id')
            ->where('m.organization_id', $this->tenant()->organizationId())
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('m.employee_id', $id))
            ->orderBy('p.last_name')->orderBy('m.document_type_code')->limit(2000)
            ->get(['m.employee_id', 'e.employee_number', 'p.last_name', 'p.middle_name', 'p.first_name', 'm.document_type_id', 'm.document_type_code', 'm.name']);

        return response()->json(['data' => $rows->map(fn ($r) => [
            'employee' => ['id' => $r->employee_id, 'employee_number' => $r->employee_number, 'full_name' => EmployeeController::fullName($r->last_name, $r->middle_name, $r->first_name)],
            'document_type' => ['id' => $r->document_type_id, 'code' => $r->document_type_code, 'name_display' => I18nText::resolve(json_decode($r->name, true))],
        ])->values()]);
    }

    // ---------------------------------------------------------------- portail agent

    /** Mes documents : pièces de mon dossier rendues visibles par les RH. */
    public function mine(): JsonResponse
    {
        $employee = EmployeeController::currentEmployee();
        $docs = $employee ? Document::query()->with('type')->where('employee_id', $employee->id)
            ->where('is_visible_to_employee', true)->where('status', 'active')->orderByDesc('created_at')->get() : collect();

        return response()->json(['data' => $docs->map(fn ($d) => $this->present($d))->values()]);
    }

    public function downloadMine(string $id, DocumentService $service): StreamedResponse
    {
        $employee = EmployeeController::currentEmployee();
        $document = $this->find($id);
        if (! $employee || $document->employee_id !== $employee->id || ! $service->canRead($document, self: true)) {
            throw ApiException::make('forbidden', 403);
        }

        return $this->stream($document, $service);
    }

    // ---------------------------------------------------------------- outils

    private function stream(Document $document, DocumentService $service): StreamedResponse
    {
        $this->audit()->log('view', 'documents', $document->id, sensitive: ! in_array($document->confidentiality, ['public', 'internal'], true));
        $stream = $service->readStream($document);
        $name = $document->original_filename ?: ($document->title.'.bin');

        return response()->streamDownload(function () use ($stream) {
            fpassthru($stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
        }, $name, [
            'Content-Type' => $document->mime_type,
            'X-Checksum-Sha256' => $document->checksum_sha256,
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function ensureReadable(Document $document, DocumentService $service): void
    {
        if (! $service->canRead($document)) {
            throw ApiException::make('forbidden', 403);
        }
    }

    private function ensureConfidentialityAllowed(?string $level): void
    {
        if (in_array($level, ['confidential', 'restricted'], true) && ! Gate::allows('employees.view_sensitive')) {
            throw ApiException::make('forbidden', 403);
        }
    }

    private function find(string $id): Document
    {
        if (! Str::isUuid($id)) {
            throw ApiException::make('not_found', 404);
        }

        return Document::query()->with(['type', 'employee.person'])->findOrFail($id);
    }

    private function rules(): array
    {
        $org = $this->tenant()->organizationId();

        return [
            'file' => ['required', 'file', 'max:'.config('sigrh.documents.max_kb'), 'extensions:'.implode(',', config('sigrh.documents.extensions'))],
            'document_type_id' => ['required', 'uuid', Rule::exists('document_types', 'id')->where(fn ($q) => $q->whereNull('organization_id')->orWhere('organization_id', $org))],
            'employee_id' => ['nullable', 'uuid', Rule::exists('employees', 'id')->where('organization_id', $org)->whereNull('deleted_at')],
            'owner_type' => ['nullable', 'required_with:owner_id', 'string', 'max:60', 'regex:/^[a-z_]+$/'],
            'owner_id' => ['nullable', 'required_with:owner_type', 'uuid'],
            'title' => ['nullable', 'string', 'max:255'],
            'language' => ['nullable', Rule::in(config('sigrh.locales'))],
            'issued_on' => ['nullable', 'date'],
            'expires_on' => ['nullable', 'date', 'after_or_equal:issued_on'],
            'confidentiality' => ['nullable', Rule::in(DocumentType::CONFIDENTIALITY)],
            'is_visible_to_employee' => ['nullable', 'boolean'],
        ];
    }

    private function present(Document $d): array
    {
        $expiresSoon = $d->expires_on && $d->expires_on->lte(now()->addDays(config('sigrh.documents.expiry_warning_days')));

        return [
            'id' => $d->id,
            'title' => $d->title,
            'document_type' => $d->type ? ['id' => $d->type->id, 'code' => $d->type->code, 'name_display' => $d->type->translate('name'), 'category' => $d->type->category] : null,
            'employee' => $d->employee ? $d->employee->summary() : null,
            'owner_type' => $d->owner_type,
            'owner_id' => $d->owner_id,
            'language' => $d->language,
            'original_filename' => $d->original_filename,
            'mime_type' => $d->mime_type,
            'size_bytes' => $d->size_bytes,
            'checksum_sha256' => $d->checksum_sha256,
            'version' => $d->version,
            'previous_version_id' => $d->previous_version_id,
            'issued_on' => $d->issued_on?->toDateString(),
            'expires_on' => $d->expires_on?->toDateString(),
            'is_expired' => $d->expires_on !== null && $d->expires_on->isPast() && ! $d->expires_on->isToday(),
            'expires_soon' => $expiresSoon,
            'confidentiality' => $d->confidentiality,
            'is_visible_to_employee' => $d->is_visible_to_employee,
            'status' => $d->status,
            'archived_at' => $d->archived_at?->toIso8601String(),
            'created_at' => $d->created_at?->toIso8601String(),
        ];
    }
}
