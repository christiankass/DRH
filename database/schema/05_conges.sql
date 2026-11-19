-- =============================================================================
-- 05 - Congés et permissions (M08)
-- Les droits (nombre de jours, conditions) ne sont PAS pré-remplis : ils sont
-- paramétrés par institution selon les textes applicables (décision ouverte D-CONG-1).
-- Le solde est TOUJOURS calculé à partir du registre des mouvements (RG013).
-- =============================================================================

CREATE TABLE leave_types (
    id                      uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id         uuid NOT NULL REFERENCES organizations (id),
    code                    varchar(30) NOT NULL,
    name                    i18n_text   NOT NULL,
    category                varchar(20) NOT NULL
        CHECK (category IN ('annual', 'circumstantial', 'maternity', 'paternity', 'sick',
                            'exceptional_permission', 'authorized_absence', 'unpaid', 'other')),
    is_paid                 boolean     NOT NULL DEFAULT true,
    tracks_balance          boolean     NOT NULL DEFAULT true,
    accrual_method          varchar(20) NOT NULL DEFAULT 'manual'
        CHECK (accrual_method IN ('none', 'annual_grant', 'monthly_accrual', 'per_event', 'manual')),
    entitlement_days        numeric(6, 2) CHECK (entitlement_days >= 0),
    day_count_method        varchar(20) NOT NULL DEFAULT 'working_days'
        CHECK (day_count_method IN ('working_days', 'calendar_days', 'hours')),
    max_carry_over_days     numeric(6, 2) CHECK (max_carry_over_days >= 0),
    max_consecutive_days    numeric(6, 2) CHECK (max_consecutive_days > 0),
    min_service_months      smallint CHECK (min_service_months >= 0),
    eligible_sex            char(1) CHECK (eligible_sex IN ('M', 'F')),
    requires_document       boolean     NOT NULL DEFAULT false,
    allows_half_day         boolean     NOT NULL DEFAULT true,
    workflow_definition_id  uuid,
    valid_from              date        NOT NULL DEFAULT CURRENT_DATE,
    valid_to                date,
    is_active               boolean     NOT NULL DEFAULT true,
    created_at              timestamptz NOT NULL DEFAULT now(),
    updated_at              timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, code),
    FOREIGN KEY (organization_id, workflow_definition_id) REFERENCES workflow_definitions (organization_id, id),
    CHECK (accrual_method IN ('none', 'manual', 'per_event') OR entitlement_days IS NOT NULL)
);
SELECT doc('leave_types', 'Types de congés et permissions paramétrables (annuel, circonstance, maternité/paternité, permission exceptionnelle, autorisation d''absence...).', '{
  "category": "Famille de congé (pour les rapports et règles communes).",
  "tracks_balance": "Le type est décompté d''un solde.",
  "accrual_method": "Mode d''acquisition des droits : attribution annuelle, acquisition mensuelle, par événement, manuelle.",
  "entitlement_days": "Droit de référence (jours) - à fixer par l''institution, aucune valeur par défaut.",
  "day_count_method": "Décompte en jours ouvrables, calendaires ou en heures.",
  "max_carry_over_days": "Report maximal sur l''exercice suivant.",
  "min_service_months": "Ancienneté minimale requise.",
  "eligible_sex": "Restriction éventuelle (selon règles applicables).",
  "workflow_definition_id": "Circuit de validation propre au type (sinon circuit par défaut)."}');

CREATE TABLE leave_requests (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    employee_id         uuid NOT NULL,
    leave_type_id       uuid NOT NULL,
    reference_number    varchar(50),
    start_date          date        NOT NULL,
    end_date            date        NOT NULL,
    start_half_day      boolean     NOT NULL DEFAULT false,
    end_half_day        boolean     NOT NULL DEFAULT false,
    days_requested      numeric(6, 2) NOT NULL CHECK (days_requested > 0),
    reason              text,
    interim_employee_id uuid,
    supporting_document_id uuid,
    decision_document_id   uuid,
    status              varchar(20) NOT NULL DEFAULT 'draft'
        CHECK (status IN ('draft', 'submitted', 'in_review', 'approved', 'rejected', 'cancelled', 'interrupted')),
    submitted_at        timestamptz,
    decided_at          timestamptz,
    decided_by          uuid REFERENCES users (id),
    actual_return_date  date,
    created_by          uuid REFERENCES users (id),
    created_at          timestamptz NOT NULL DEFAULT now(),
    updated_at          timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id)            REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, leave_type_id)          REFERENCES leave_types (organization_id, id),
    FOREIGN KEY (organization_id, interim_employee_id)    REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, supporting_document_id) REFERENCES documents (organization_id, id),
    FOREIGN KEY (organization_id, decision_document_id)   REFERENCES documents (organization_id, id),
    CHECK (end_date >= start_date),
    CHECK (status NOT IN ('approved', 'rejected') OR (decided_by IS NOT NULL AND decided_at IS NOT NULL)),
    CHECK (interim_employee_id IS DISTINCT FROM employee_id),
    -- pas deux demandes actives qui se chevauchent pour un même agent
    EXCLUDE USING gist (employee_id WITH =, daterange(start_date, end_date, '[]') WITH &&)
        WHERE (status IN ('submitted', 'in_review', 'approved'))
);
CREATE UNIQUE INDEX leave_requests_ref_uq ON leave_requests (organization_id, reference_number) WHERE reference_number IS NOT NULL;
SELECT doc('leave_requests', 'Demandes de congé et de permission. Circuit : agent -> avis chef de service -> contrôle RH -> décision de l''autorité (RG006, via workflow_instances).', '{
  "days_requested": "Nombre de jours décomptés (calculé selon day_count_method, jours fériés exclus).",
  "interim_employee_id": "Agent assurant l''intérim.",
  "decision_document_id": "Décision/autorisation générée (FR ou EN selon la langue de l''agent).",
  "status": "draft, submitted, in_review, approved, rejected, cancelled, interrupted (rappel anticipé).",
  "actual_return_date": "Date effective de reprise."}');

ALTER TABLE absence_records
    ADD FOREIGN KEY (organization_id, leave_request_id) REFERENCES leave_requests (organization_id, id);

CREATE TABLE leave_balance_movements (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    employee_id         uuid NOT NULL,
    leave_type_id       uuid NOT NULL,
    leave_year          smallint    NOT NULL CHECK (leave_year BETWEEN 2000 AND 2100),
    movement_type       varchar(20) NOT NULL
        CHECK (movement_type IN ('grant', 'accrual', 'consumption', 'reversal', 'carry_over', 'expiry', 'adjustment')),
    days                numeric(6, 2) NOT NULL CHECK (days <> 0),
    leave_request_id    uuid,
    effective_date      date        NOT NULL,
    reason              text,
    created_by          uuid REFERENCES users (id),
    created_at          timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id)      REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, leave_type_id)    REFERENCES leave_types (organization_id, id),
    FOREIGN KEY (organization_id, leave_request_id) REFERENCES leave_requests (organization_id, id),
    CHECK (movement_type <> 'consumption' OR (days < 0 AND leave_request_id IS NOT NULL)),
    CHECK (movement_type NOT IN ('grant', 'accrual', 'carry_over') OR days > 0),
    CHECK (movement_type <> 'adjustment' OR COALESCE(reason, '') <> '')
);
CREATE INDEX leave_movements_balance_idx ON leave_balance_movements (organization_id, employee_id, leave_type_id, leave_year);
CREATE TRIGGER leave_balance_movements_append_only BEFORE UPDATE OR DELETE ON leave_balance_movements
    FOR EACH ROW EXECUTE FUNCTION app_forbid_change();
SELECT doc('leave_balance_movements', 'Registre (ajout seul) des droits et consommations de congés. Une erreur se corrige par un mouvement inverse (reversal/adjustment).', '{
  "leave_year": "Exercice de rattachement des droits.",
  "movement_type": "grant/accrual (+), consumption (-), reversal (annulation d''une consommation), carry_over, expiry, adjustment.",
  "days": "Nombre de jours signé (+ crédit, - débit).",
  "leave_request_id": "Demande à l''origine d''une consommation."}');

-- Soldes calculés (RG013) : vue plutôt que table pour éviter toute divergence.
CREATE VIEW leave_balances WITH (security_invoker = true) AS
SELECT m.organization_id,
       m.employee_id,
       m.leave_type_id,
       m.leave_year,
       SUM(m.days) FILTER (WHERE m.movement_type IN ('grant', 'accrual'))            AS entitled_days,
       SUM(m.days) FILTER (WHERE m.movement_type = 'carry_over')                     AS carried_over_days,
       -SUM(m.days) FILTER (WHERE m.movement_type IN ('consumption', 'reversal'))    AS taken_days,
       SUM(m.days) FILTER (WHERE m.movement_type IN ('expiry', 'adjustment'))        AS adjusted_days,
       SUM(m.days)                                                                    AS balance_days
FROM leave_balance_movements m
GROUP BY m.organization_id, m.employee_id, m.leave_type_id, m.leave_year;
COMMENT ON VIEW leave_balances IS 'Soldes de congés par agent, type et exercice, recalculés à partir du registre des mouvements validés (RG013).';
