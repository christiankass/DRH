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
    /** Actions du schéma (audit_logs.action). Tout autre code est un « événement » rattaché à l'une d'elles. */
    public const ACTIONS = ['create', 'update', 'delete', 'view', 'export', 'approve', 'reject',
        'login', 'logout', 'permission_change', 'cross_org_access', 'sync', 'security'];

    /** Événement applicatif => action du journal (le code de l'événement va dans new_values.event). */
    private const EVENTS = [
        'mfa_enabled' => 'security', 'mfa_disabled' => 'security', 'mfa_reset' => 'security',
        'mfa_recovery_code_used' => 'security', 'mfa_recovery_codes_regenerated' => 'security',
        'password_reset_requested' => 'security', 'password_reset' => 'security', 'password_changed' => 'security',
        'invitation_sent' => 'security', 'invitation_accepted' => 'security', 'user_unlocked' => 'security',
        'user_invited' => 'create', 'user_attached' => 'create', 'role_created' => 'create', 'organization_created' => 'create',
        'role_updated' => 'permission_change', 'role_deleted' => 'permission_change', 'roles_assigned' => 'permission_change',
        'membership_active' => 'permission_change', 'membership_suspended' => 'permission_change',
        'organization_updated' => 'update',
    ];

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
        if (! in_array($action, self::ACTIONS, true)) {
            $newValues = ['event' => $action, ...($newValues ?? [])];
            $action = self::EVENTS[$action] ?? 'update';
        }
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
