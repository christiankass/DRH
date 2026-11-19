<?php

namespace App\Modules\Core\Audit;

use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Écrit dans audit_logs (ajout seul) les opérations applicatives : connexions, consultations et
 * exports de données sensibles, accès inter-institutions. Les modifications de lignes sont
 * déjà tracées par le déclencheur app_audit_row() côté base.
 */
class AuditLogger
{
    public function __construct(private readonly TenantContext $tenant, private readonly Request $request) {}

    public function log(
        string $action,
        string $entityType,
        ?string $entityId = null,
        bool $sensitive = false,
        ?string $justification = null,
        ?string $organizationId = null,
        ?string $userId = null,
        ?array $newValues = null,
    ): void {
        DB::table('audit_logs')->insert([
            'organization_id' => $organizationId ?? $this->tenant->organizationId(),
            'user_id' => $userId ?? $this->tenant->userId(),
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'new_values' => $newValues === null ? null : json_encode($newValues, JSON_UNESCAPED_UNICODE),
            'is_sensitive' => $sensitive,
            'justification' => $justification,
            'ip_address' => $this->request->ip(),
            'user_agent' => substr((string) $this->request->userAgent(), 0, 1000) ?: null,
            'request_id' => $this->request->attributes->get('request_id'),
            'source' => 'app',
        ]);
    }
}
