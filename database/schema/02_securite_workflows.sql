-- =============================================================================
-- 02 - Sécurité, habilitations et workflows de validation (M01, M18)
-- =============================================================================

CREATE TABLE users (
    id                      uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    email                   citext       NOT NULL UNIQUE,
    username                varchar(60)  UNIQUE,
    display_name            varchar(150) NOT NULL,
    password_hash           varchar(255),
    locale                  locale_code  NOT NULL DEFAULT 'fr' REFERENCES languages (code),
    timezone                varchar(50),
    mfa_enabled             boolean      NOT NULL DEFAULT false,
    mfa_secret_encrypted    text,
    mfa_recovery_codes_encrypted text,
    is_platform_admin       boolean      NOT NULL DEFAULT false,
    status                  varchar(20)  NOT NULL DEFAULT 'active'
        CHECK (status IN ('invited', 'active', 'locked', 'disabled')),
    failed_login_count      smallint     NOT NULL DEFAULT 0,
    password_changed_at     timestamptz,
    last_login_at           timestamptz,
    email_verified_at       timestamptz,
    remember_token          varchar(100),
    created_at              timestamptz  NOT NULL DEFAULT now(),
    updated_at              timestamptz  NOT NULL DEFAULT now(),
    deleted_at              timestamptz,
    CHECK (NOT mfa_enabled OR mfa_secret_encrypted IS NOT NULL)
);
SELECT doc('users', 'Comptes de connexion. Un compte peut être rattaché à plusieurs institutions (user_organizations) et, pour le portail agent, à un dossier agent.', '{
  "email": "Identifiant de connexion (insensible à la casse).",
  "password_hash": "Empreinte bcrypt/argon2 (jamais le mot de passe). NULL si SSO.",
  "locale": "Langue d''interface préférée (fr/en). Utilisée aussi pour les notifications et documents personnels.",
  "mfa_enabled": "Authentification multifacteur active (obligatoire pour les profils sensibles).",
  "mfa_secret_encrypted": "Secret TOTP chiffré par l''application.",
  "is_platform_admin": "Administrateur national de la plateforme (accès multi-institutions tracé).",
  "status": "invited, active, locked (trop d''échecs), disabled.",
  "failed_login_count": "Compteur d''échecs pour le verrouillage automatique."}');

CREATE TABLE permissions (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    code            varchar(100) NOT NULL UNIQUE,
    module          varchar(10)  NOT NULL,
    name            i18n_text    NOT NULL,
    is_sensitive    boolean      NOT NULL DEFAULT false,
    created_at      timestamptz  NOT NULL DEFAULT now()
);
SELECT doc('permissions', 'Catalogue des permissions élémentaires (défini par le code applicatif, libellés bilingues).', '{
  "code": "Code de permission, ex. employees.view, payroll.approve, discipline.view.",
  "module": "Module fonctionnel (M01...M18).",
  "is_sensitive": "Permission sur données sensibles (paie, discipline, données personnelles) : MFA exigée et consultation journalisée."}');

CREATE TABLE roles (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid REFERENCES organizations (id),
    code            varchar(60)  NOT NULL,
    name            i18n_text    NOT NULL,
    scope_level     varchar(20)  NOT NULL DEFAULT 'organization'
        CHECK (scope_level IN ('national', 'organization')),
    is_system       boolean      NOT NULL DEFAULT false,
    created_at      timestamptz  NOT NULL DEFAULT now(),
    updated_at      timestamptz  NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    CHECK (scope_level = 'organization' OR organization_id IS NULL)
);
CREATE UNIQUE INDEX roles_uq ON roles
    (COALESCE(organization_id, '00000000-0000-0000-0000-000000000000'::uuid), code);
SELECT doc('roles', 'Rôles configurables (Administrateur national, Directeur RH, Responsable paie, Chef de service, Agent, Auditeur...). organization_id NULL = modèle national réutilisable.', '{
  "scope_level": "national = rôle transverse ; organization = rôle propre à une institution.",
  "is_system": "Rôle fourni par la plateforme, non supprimable."}');

CREATE TABLE role_permissions (
    role_id         uuid NOT NULL REFERENCES roles (id) ON DELETE CASCADE,
    permission_id   uuid NOT NULL REFERENCES permissions (id) ON DELETE CASCADE,
    PRIMARY KEY (role_id, permission_id)
);
SELECT doc('role_permissions', 'Association N-N rôles / permissions.');

CREATE TABLE user_organizations (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    user_id         uuid NOT NULL REFERENCES users (id),
    employee_id     uuid,          -- FK ajoutée en 03 (dossier agent du titulaire du compte)
    is_default      boolean     NOT NULL DEFAULT false,
    status          varchar(20) NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'suspended', 'revoked')),
    valid_from      date        NOT NULL DEFAULT CURRENT_DATE,
    valid_to        date,
    granted_by      uuid REFERENCES users (id),
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, user_id)
);
CREATE UNIQUE INDEX user_organizations_one_default ON user_organizations (user_id) WHERE is_default;
SELECT doc('user_organizations', 'Rattachement d''un compte à une institution. Détermine la liste app.organization_ids injectée dans la session PostgreSQL.', '{
  "employee_id": "Dossier agent lié au compte dans cette institution (portail personnel).",
  "is_default": "Institution active à la connexion.",
  "granted_by": "Auteur de l''habilitation (traçabilité)."}');

CREATE TABLE user_role_assignments (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    user_id         uuid NOT NULL REFERENCES users (id),
    role_id         uuid NOT NULL REFERENCES roles (id),
    scope_type      varchar(20) NOT NULL DEFAULT 'organization'
        CHECK (scope_type IN ('organization', 'site', 'department', 'self')),
    scope_id        uuid,
    valid_from      date        NOT NULL DEFAULT CURRENT_DATE,
    valid_to        date,
    granted_by      uuid REFERENCES users (id),
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, user_id) REFERENCES user_organizations (organization_id, user_id),
    CHECK ((scope_type IN ('organization', 'self')) = (scope_id IS NULL))
);
SELECT doc('user_role_assignments', 'Attribution d''un rôle à un utilisateur, avec un périmètre : toute l''institution, un site, une unité (et ses sous-unités) ou son propre dossier.', '{
  "scope_type": "Périmètre du rôle.",
  "scope_id": "Identifiant du site ou de l''unité si scope_type = site / department.",
  "valid_from": "Début de l''habilitation (délégations temporaires possibles).",
  "valid_to": "Fin de l''habilitation."}');

CREATE TABLE login_history (
    id              bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id         uuid REFERENCES users (id),
    email_attempted citext,
    organization_id uuid REFERENCES organizations (id),
    occurred_at     timestamptz NOT NULL DEFAULT now(),
    success         boolean     NOT NULL,
    failure_reason  varchar(50),
    ip_address      inet,
    user_agent      text,
    mfa_used        boolean     NOT NULL DEFAULT false
);
CREATE INDEX login_history_user_idx ON login_history (user_id, occurred_at DESC);
CREATE TRIGGER login_history_append_only BEFORE UPDATE OR DELETE ON login_history
    FOR EACH ROW EXECUTE FUNCTION app_forbid_change();
SELECT doc('login_history', 'Historique des connexions et tentatives (ajout seul).');

-- ---------------------------------------------------------------- workflows configurables
CREATE TABLE workflow_definitions (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    code            varchar(60)  NOT NULL,
    subject_type    varchar(60)  NOT NULL,
    name            i18n_text    NOT NULL,
    version         integer      NOT NULL DEFAULT 1,
    is_active       boolean      NOT NULL DEFAULT true,
    conditions      jsonb        NOT NULL DEFAULT '{}'::jsonb,
    created_at      timestamptz  NOT NULL DEFAULT now(),
    updated_at      timestamptz  NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, code, version)
);
SELECT doc('workflow_definitions', 'Circuits de validation paramétrables par institution (congés, missions, mutations, corrections de présence, recrutement...).', '{
  "subject_type": "Type d''objet validé : leave_request, mission, career_event, attendance_adjustment, payroll_adjustment, application...",
  "version": "Version du circuit ; les demandes en cours gardent la version de leur création.",
  "conditions": "Critères d''application (ex. type de congé, durée > N jours)."}');

CREATE TABLE workflow_steps (
    id                      uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id         uuid NOT NULL REFERENCES organizations (id),
    workflow_definition_id  uuid NOT NULL,
    step_order              smallint    NOT NULL CHECK (step_order > 0),
    name                    i18n_text   NOT NULL,
    approver_type           varchar(30) NOT NULL
        CHECK (approver_type IN ('supervisor', 'unit_head', 'role', 'user')),
    approver_role_id        uuid REFERENCES roles (id),
    approver_user_id        uuid REFERENCES users (id),
    action_kind             varchar(20) NOT NULL DEFAULT 'decision'
        CHECK (action_kind IN ('opinion', 'control', 'decision')),
    sla_hours               integer CHECK (sla_hours > 0),
    UNIQUE (organization_id, id),
    UNIQUE (workflow_definition_id, step_order),
    FOREIGN KEY (organization_id, workflow_definition_id) REFERENCES workflow_definitions (organization_id, id) ON DELETE CASCADE,
    CHECK (approver_type <> 'role' OR approver_role_id IS NOT NULL),
    CHECK (approver_type <> 'user' OR approver_user_id IS NOT NULL)
);
SELECT doc('workflow_steps', 'Étapes ordonnées d''un circuit. Ex. congé : avis du chef de service -> contrôle RH -> décision de l''autorité.', '{
  "approver_type": "supervisor = supérieur hiérarchique, unit_head = responsable de l''unité, role = tout titulaire du rôle, user = personne désignée.",
  "action_kind": "opinion = avis, control = contrôle, decision = décision finale.",
  "sla_hours": "Délai cible de traitement (relances)."}');

CREATE TABLE workflow_instances (
    id                      uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id         uuid NOT NULL REFERENCES organizations (id),
    workflow_definition_id  uuid NOT NULL,
    subject_type            varchar(60) NOT NULL,
    subject_id              uuid        NOT NULL,
    status                  varchar(20) NOT NULL DEFAULT 'in_progress'
        CHECK (status IN ('in_progress', 'approved', 'rejected', 'cancelled')),
    current_step_order      smallint,
    started_by              uuid REFERENCES users (id),
    started_at              timestamptz NOT NULL DEFAULT now(),
    completed_at            timestamptz,
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, workflow_definition_id) REFERENCES workflow_definitions (organization_id, id)
);
CREATE UNIQUE INDEX workflow_instances_active_uq ON workflow_instances (subject_type, subject_id)
    WHERE status = 'in_progress';
SELECT doc('workflow_instances', 'Exécution d''un circuit pour un objet donné (relation polymorphe subject_type/subject_id, au sens Laravel morphTo).', '{
  "subject_type": "Type de l''objet (identique à workflow_definitions.subject_type).",
  "subject_id": "Identifiant de l''objet validé.",
  "current_step_order": "Étape en attente."}');

CREATE TABLE workflow_actions (
    id                      uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id         uuid NOT NULL REFERENCES organizations (id),
    workflow_instance_id    uuid NOT NULL,
    step_order              smallint    NOT NULL,
    actor_user_id           uuid NOT NULL REFERENCES users (id),
    on_behalf_of_user_id    uuid REFERENCES users (id),
    action                  varchar(20) NOT NULL
        CHECK (action IN ('approve', 'reject', 'return', 'comment', 'delegate', 'cancel')),
    comment                 text,
    acted_at                timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, workflow_instance_id) REFERENCES workflow_instances (organization_id, id)
);
CREATE TRIGGER workflow_actions_append_only BEFORE UPDATE OR DELETE ON workflow_actions
    FOR EACH ROW EXECUTE FUNCTION app_forbid_change();
SELECT doc('workflow_actions', 'Journal des avis et décisions de chaque étape (ajout seul).', '{
  "on_behalf_of_user_id": "Titulaire initial en cas de délégation.",
  "action": "approve, reject, return (renvoi pour complément), comment, delegate, cancel."}');
