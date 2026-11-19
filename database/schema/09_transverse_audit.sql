-- =============================================================================
-- 09 - Notifications, modèles de documents bilingues, audit, exports, intégrations
--      (M01, M16, M17, M18)
-- =============================================================================

CREATE TABLE notification_templates (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid REFERENCES organizations (id),
    code            varchar(80) NOT NULL,
    channel         varchar(10) NOT NULL CHECK (channel IN ('in_app', 'email', 'sms')),
    language        locale_code NOT NULL REFERENCES languages (code),
    subject         varchar(255),
    body            text        NOT NULL,
    is_active       boolean     NOT NULL DEFAULT true,
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id)
);
CREATE UNIQUE INDEX notification_templates_uq ON notification_templates
    (COALESCE(organization_id, '00000000-0000-0000-0000-000000000000'::uuid), code, channel, language);
SELECT doc('notification_templates', 'Modèles de notifications par événement, canal et langue (une ligne FR et une ligne EN). NULL = modèle national surchargeable.', '{
  "code": "Événement déclencheur, ex. leave_request.approved, contract.expiring, payslip.published.",
  "body": "Gabarit avec variables, ex. {{employee_name}}."}');

CREATE TABLE notifications (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    user_id         uuid NOT NULL REFERENCES users (id),
    template_code   varchar(80) NOT NULL,
    channel         varchar(10) NOT NULL CHECK (channel IN ('in_app', 'email', 'sms')),
    language        locale_code NOT NULL REFERENCES languages (code),
    data            jsonb       NOT NULL DEFAULT '{}'::jsonb,
    rendered_subject varchar(255),
    rendered_body   text,
    subject_type    varchar(60),
    subject_id      uuid,
    status          varchar(20) NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending', 'sent', 'delivered', 'failed', 'read')),
    sent_at         timestamptz,
    read_at         timestamptz,
    error           text,
    created_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id)
);
CREATE INDEX notifications_user_idx ON notifications (user_id, created_at DESC) WHERE read_at IS NULL;
SELECT doc('notifications', 'Notifications envoyées aux utilisateurs, rendues dans la langue du destinataire.', '{
  "language": "Langue de rendu = langue préférée de l''utilisateur.",
  "data": "Variables de rendu.",
  "subject_type": "Objet concerné (lien profond dans l''interface)."}');

CREATE TABLE document_templates (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid REFERENCES organizations (id),
    code            varchar(80) NOT NULL,
    language        locale_code NOT NULL REFERENCES languages (code),
    version         integer     NOT NULL DEFAULT 1,
    name            varchar(150) NOT NULL,
    output_format   varchar(10) NOT NULL DEFAULT 'pdf' CHECK (output_format IN ('pdf', 'docx', 'xlsx')),
    template_body   text        NOT NULL,
    is_active       boolean     NOT NULL DEFAULT true,
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id)
);
CREATE UNIQUE INDEX document_templates_uq ON document_templates
    (COALESCE(organization_id, '00000000-0000-0000-0000-000000000000'::uuid), code, language, version);
SELECT doc('document_templates', 'Modèles des documents générés en FR et EN : bulletin de paie, ordre de mission, décision de congé, fiche d''engagement, attestation, certificat de travail.', '{
  "code": "Type de document, ex. payslip, mission_order, leave_decision, employment_certificate.",
  "template_body": "Gabarit (Blade/HTML) avec variables."}');

-- ---------------------------------------------------------------- audit (RG008, RG015)
CREATE TABLE audit_logs (
    id              bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    organization_id uuid REFERENCES organizations (id),
    user_id         uuid,
    action          varchar(20) NOT NULL
        CHECK (action IN ('create', 'update', 'delete', 'view', 'export', 'approve', 'reject',
                          'login', 'logout', 'permission_change', 'cross_org_access', 'sync')),
    entity_type     varchar(60) NOT NULL,
    entity_id       text,
    old_values      jsonb,
    new_values      jsonb,
    is_sensitive    boolean     NOT NULL DEFAULT false,
    justification   text,
    ip_address      inet,
    user_agent      text,
    request_id      varchar(64),
    source          varchar(10) NOT NULL DEFAULT 'app' CHECK (source IN ('app', 'db', 'edge', 'api')),
    occurred_at     timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX audit_logs_entity_idx ON audit_logs (entity_type, entity_id, occurred_at DESC);
CREATE INDEX audit_logs_org_idx    ON audit_logs (organization_id, occurred_at DESC);
CREATE INDEX audit_logs_user_idx   ON audit_logs (user_id, occurred_at DESC);
CREATE TRIGGER audit_logs_append_only BEFORE UPDATE OR DELETE ON audit_logs
    FOR EACH ROW EXECUTE FUNCTION app_forbid_change();
SELECT doc('audit_logs', 'Journal d''audit en ajout seul : modifications (trigger base de données), consultations et exports de données sensibles (application), accès inter-institutions. À partitionner par mois en production.', '{
  "action": "Nature de l''opération ; view/export pour les consultations de données sensibles.",
  "entity_type": "Table ou objet concerné.",
  "old_values": "Valeurs avant modification.",
  "new_values": "Valeurs après modification.",
  "is_sensitive": "Opération sur données sensibles (paie, discipline, données personnelles).",
  "justification": "Motif déclaré (obligatoire pour cross_org_access).",
  "request_id": "Identifiant de la requête HTTP (corrélation avec les logs).",
  "source": "db = trigger PostgreSQL, app = Laravel, edge = serveur local."}');

-- Trigger d'audit générique (filet de sécurité côté base, en complément de Laravel).
-- Les colonnes chiffrées/secrètes sont masquées.
CREATE OR REPLACE FUNCTION app_audit_row() RETURNS trigger
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
    v_old jsonb; v_new jsonb; v_org uuid; v_id text;
    v_mask text[] := ARRAY['password_hash', 'mfa_secret_encrypted', 'mfa_recovery_codes_encrypted',
                           'account_number_encrypted', 'remember_token'];
BEGIN
    IF TG_OP <> 'INSERT' THEN v_old := to_jsonb(OLD) - v_mask; END IF;
    IF TG_OP <> 'DELETE' THEN v_new := to_jsonb(NEW) - v_mask; END IF;
    v_org := NULLIF(COALESCE(v_new->>'organization_id', v_old->>'organization_id'), '')::uuid;
    v_id  := COALESCE(v_new->>'id', v_old->>'id');
    IF TG_OP = 'UPDATE' AND v_old = v_new THEN RETURN NEW; END IF;
    INSERT INTO audit_logs (organization_id, user_id, action, entity_type, entity_id,
                            old_values, new_values, is_sensitive, source)
    VALUES (v_org, app_current_user_id(),
            CASE TG_OP WHEN 'INSERT' THEN 'create' ELSE lower(TG_OP) END, TG_TABLE_NAME, v_id,
            v_old, v_new, COALESCE(TG_ARGV[0]::boolean, false), 'db');
    RETURN COALESCE(NEW, OLD);
END $$;

DO $$
DECLARE r record;
BEGIN
    FOR r IN SELECT * FROM (VALUES
        ('employees', false), ('people', true), ('employment_contracts', false), ('employee_assignments', false),
        ('employee_grades', false), ('career_events', false), ('employee_status_history', false),
        ('employee_compensations', true), ('employee_payment_methods', true), ('salary_grids', true),
        ('salary_scales', true), ('payroll_rules', true), ('payroll_runs', true), ('payroll_adjustments', true),
        ('payment_batches', true), ('payment_records', true), ('payroll_sync_waivers', true),
        ('attendance_adjustments', false), ('leave_requests', false), ('disciplinary_cases', true),
        ('disciplinary_decisions', true), ('employee_exits', false), ('users', true),
        ('user_organizations', true), ('user_role_assignments', true), ('role_permissions', true),
        ('organization_settings', false), ('edge_nodes', false)
    ) AS t(tbl, sensitive)
    LOOP
        EXECUTE format('CREATE TRIGGER %I AFTER INSERT OR UPDATE OR DELETE ON %I
                        FOR EACH ROW EXECUTE FUNCTION app_audit_row(%L)',
                       r.tbl || '_audit', r.tbl, r.sensitive);
    END LOOP;
END $$;

CREATE TABLE data_exports (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    user_id         uuid NOT NULL REFERENCES users (id),
    export_type     varchar(60) NOT NULL,
    format          varchar(10) NOT NULL CHECK (format IN ('pdf', 'xlsx', 'csv', 'json')),
    filters         jsonb       NOT NULL DEFAULT '{}'::jsonb,
    row_count       integer,
    contains_sensitive boolean  NOT NULL DEFAULT false,
    justification   text,
    document_id     uuid,
    approved_by     uuid REFERENCES users (id),
    created_at      timestamptz NOT NULL DEFAULT now(),
    expires_at      timestamptz,
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, document_id) REFERENCES documents (organization_id, id),
    CHECK (NOT contains_sensitive OR COALESCE(justification, '') <> '')
);
SELECT doc('data_exports', 'Registre des exports de données (contrôle des exports, §8.11). Un export de données sensibles exige une justification.', '{
  "export_type": "Rapport ou jeu de données exporté (états de paie, liste du personnel...).",
  "expires_at": "Date de purge du fichier généré."}');

CREATE TABLE integration_logs (
    id              bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    organization_id uuid REFERENCES organizations (id),
    integration     varchar(40) NOT NULL,
    direction       varchar(10) NOT NULL CHECK (direction IN ('inbound', 'outbound')),
    operation       varchar(100) NOT NULL,
    idempotency_key varchar(100),
    status          varchar(20) NOT NULL CHECK (status IN ('success', 'failure', 'retrying')),
    http_status     smallint,
    request_summary jsonb,
    response_summary jsonb,
    error           text,
    duration_ms     integer,
    occurred_at     timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX integration_logs_idx ON integration_logs (organization_id, integration, occurred_at DESC);
CREATE UNIQUE INDEX integration_logs_idem_uq ON integration_logs (integration, idempotency_key)
    WHERE idempotency_key IS NOT NULL AND status = 'success';
SELECT doc('integration_logs', 'Journal des échanges avec les systèmes externes (pointeuses, banques, opérateurs mobile money, SMS, email, systèmes financiers).', '{
  "integration": "Système, ex. hikvision, bank_x, sms_gateway.",
  "idempotency_key": "Clé d''idempotence de l''opération (une seule réussite par clé)."}');
