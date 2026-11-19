-- =============================================================================
-- 08 - Évaluations, missions, discipline et distinctions, départs et retraites
--      (M12, M13, M14, M15)
-- =============================================================================

-- ---------------------------------------------------------------- évaluations (M12)
CREATE TABLE performance_cycles (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    code            varchar(30) NOT NULL,
    name            i18n_text   NOT NULL,
    period_start    date        NOT NULL,
    period_end      date        NOT NULL,
    status          varchar(20) NOT NULL DEFAULT 'planned'
        CHECK (status IN ('planned', 'objectives_setting', 'in_progress', 'review', 'closed')),
    rating_scale    jsonb       NOT NULL DEFAULT '{}'::jsonb,
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, code),
    CHECK (period_end >= period_start)
);
SELECT doc('performance_cycles', 'Campagnes d''évaluation périodiques.', '{
  "rating_scale": "Échelle de notation de la campagne (bornes, mentions bilingues)."}');

CREATE TABLE performance_criteria (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    code            varchar(30) NOT NULL,
    name            i18n_text   NOT NULL,
    description     i18n_text,
    default_weight  numeric(5, 2) CHECK (default_weight >= 0),
    is_active       boolean     NOT NULL DEFAULT true,
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, code)
);
SELECT doc('performance_criteria', 'Indicateurs d''évaluation : ponctualité, productivité, discipline, compétences, collaboration, performance...');

CREATE TABLE performance_objectives (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    performance_cycle_id uuid NOT NULL,
    employee_id         uuid,
    department_id       uuid,
    title               varchar(255) NOT NULL,
    description         text,
    indicator           varchar(255),
    target_value        varchar(100),
    achieved_value      varchar(100),
    weight              numeric(5, 2) CHECK (weight >= 0),
    achievement_rate    numeric(5, 2) CHECK (achievement_rate >= 0),
    status              varchar(20) NOT NULL DEFAULT 'draft'
        CHECK (status IN ('draft', 'agreed', 'in_progress', 'achieved', 'partially_achieved', 'not_achieved', 'cancelled')),
    created_at          timestamptz NOT NULL DEFAULT now(),
    updated_at          timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, performance_cycle_id) REFERENCES performance_cycles (organization_id, id),
    FOREIGN KEY (organization_id, employee_id)          REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, department_id)        REFERENCES departments (organization_id, id),
    CHECK ((employee_id IS NULL) <> (department_id IS NULL))
);
SELECT doc('performance_objectives', 'Objectifs individuels (employee_id) ou collectifs (department_id) d''une campagne.');

CREATE TABLE performance_reviews (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    performance_cycle_id uuid NOT NULL,
    employee_id         uuid NOT NULL,
    reviewer_employee_id uuid,
    review_type         varchar(20) NOT NULL CHECK (review_type IN ('self', 'supervisor', 'calibration')),
    overall_score       numeric(6, 2),
    overall_rating_code varchar(30),
    strengths           text,
    improvement_areas   text,
    comments            text,
    employee_comment    text,
    status              varchar(20) NOT NULL DEFAULT 'draft'
        CHECK (status IN ('draft', 'submitted', 'acknowledged', 'contested', 'final')),
    submitted_at        timestamptz,
    acknowledged_at     timestamptz,
    created_at          timestamptz NOT NULL DEFAULT now(),
    updated_at          timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (performance_cycle_id, employee_id, review_type),
    FOREIGN KEY (organization_id, performance_cycle_id) REFERENCES performance_cycles (organization_id, id),
    FOREIGN KEY (organization_id, employee_id)          REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, reviewer_employee_id) REFERENCES employees (organization_id, id),
    CHECK (review_type <> 'self' OR reviewer_employee_id IS NULL OR reviewer_employee_id = employee_id)
);
SELECT doc('performance_reviews', 'Évaluations : autoévaluation, évaluation par le supérieur, harmonisation. L''agent prend connaissance et peut commenter ou contester.', '{
  "reviewer_employee_id": "Évaluateur (supérieur hiérarchique).",
  "overall_rating_code": "Mention selon l''échelle de la campagne.",
  "employee_comment": "Observations de l''agent évalué."}');

CREATE TABLE performance_review_scores (
    id                      uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id         uuid NOT NULL REFERENCES organizations (id),
    performance_review_id   uuid NOT NULL,
    performance_criterion_id uuid,
    performance_objective_id uuid,
    competency_id           uuid REFERENCES competencies (id),
    score                   numeric(6, 2) NOT NULL,
    weight                  numeric(5, 2),
    comment                 text,
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, performance_review_id)    REFERENCES performance_reviews (organization_id, id) ON DELETE CASCADE,
    FOREIGN KEY (organization_id, performance_criterion_id) REFERENCES performance_criteria (organization_id, id),
    FOREIGN KEY (organization_id, performance_objective_id) REFERENCES performance_objectives (organization_id, id),
    CHECK (num_nonnulls(performance_criterion_id, performance_objective_id, competency_id) = 1)
);
SELECT doc('performance_review_scores', 'Notes détaillées d''une évaluation, par critère, objectif ou compétence.');

-- ---------------------------------------------------------------- missions (M13)
CREATE TABLE missions (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    reference_number    varchar(50) NOT NULL,
    purpose             text        NOT NULL,
    mission_type        varchar(20) NOT NULL DEFAULT 'domestic'
        CHECK (mission_type IN ('domestic', 'international', 'emergency_deployment')),
    destination_province_id uuid REFERENCES provinces (id),
    destination_text    varchar(255) NOT NULL,
    departure_date      date        NOT NULL,
    return_date         date        NOT NULL,
    transport_mode      varchar(30),
    funding_source      varchar(150),
    budget_line         varchar(60),
    requesting_department_id uuid,
    status              varchar(20) NOT NULL DEFAULT 'draft'
        CHECK (status IN ('draft', 'submitted', 'approved', 'rejected', 'in_progress', 'completed', 'closed', 'cancelled')),
    order_document_id   uuid,
    requested_by        uuid REFERENCES users (id),
    approved_by         uuid REFERENCES users (id),
    approved_at         timestamptz,
    created_at          timestamptz NOT NULL DEFAULT now(),
    updated_at          timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, reference_number),
    FOREIGN KEY (organization_id, requesting_department_id) REFERENCES departments (organization_id, id),
    FOREIGN KEY (organization_id, order_document_id)        REFERENCES documents (organization_id, id),
    CHECK (return_date >= departure_date),
    CHECK (status NOT IN ('approved', 'in_progress', 'completed', 'closed') OR approved_by IS NOT NULL)
);
SELECT doc('missions', 'Ordres de mission (ex. mission INSP en province pour la surveillance épidémiologique) ; déploiements d''urgence COUSP.', '{
  "reference_number": "Numéro de l''ordre de mission.",
  "destination_text": "Lieu(x) de mission.",
  "funding_source": "Bailleur / budget finançant la mission.",
  "order_document_id": "Ordre de mission généré (FR/EN)."}');

CREATE TABLE mission_participants (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    mission_id          uuid NOT NULL,
    employee_id         uuid NOT NULL,
    role                varchar(60),
    daily_allowance     money_amount,
    allowance_days      numeric(5, 1),
    currency            currency_code REFERENCES currencies (code),
    advance_amount      money_amount,
    advance_paid_at     timestamptz,
    settlement_status   varchar(20) NOT NULL DEFAULT 'pending'
        CHECK (settlement_status IN ('pending', 'justified', 'settled', 'refund_due')),
    UNIQUE (organization_id, id),
    UNIQUE (mission_id, employee_id),
    FOREIGN KEY (organization_id, mission_id)  REFERENCES missions (organization_id, id) ON DELETE CASCADE,
    FOREIGN KEY (organization_id, employee_id) REFERENCES employees (organization_id, id)
);
SELECT doc('mission_participants', 'Agents désignés pour une mission, frais de séjour et avances. Les taux de frais de mission sont paramétrés par l''institution.', '{
  "daily_allowance": "Indemnité journalière appliquée.",
  "advance_amount": "Avance versée avant départ.",
  "settlement_status": "État de la justification des dépenses."}');

CREATE TABLE mission_expenses (
    id                      uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id         uuid NOT NULL REFERENCES organizations (id),
    mission_participant_id  uuid NOT NULL,
    expense_category        varchar(30) NOT NULL
        CHECK (expense_category IN ('transport', 'accommodation', 'meals', 'per_diem', 'communication', 'other')),
    expense_date            date,
    amount                  money_amount NOT NULL CHECK (amount > 0),
    currency                currency_code NOT NULL REFERENCES currencies (code),
    description             text,
    receipt_document_id     uuid,
    status                  varchar(20) NOT NULL DEFAULT 'submitted'
        CHECK (status IN ('submitted', 'accepted', 'rejected')),
    reviewed_by             uuid REFERENCES users (id),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, mission_participant_id) REFERENCES mission_participants (organization_id, id) ON DELETE CASCADE,
    FOREIGN KEY (organization_id, receipt_document_id)    REFERENCES documents (organization_id, id)
);
SELECT doc('mission_expenses', 'Justification des dépenses de mission (pièces jointes).');

CREATE TABLE mission_reports (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    mission_id      uuid NOT NULL,
    submitted_by_employee_id uuid NOT NULL,
    summary         text        NOT NULL,
    document_id     uuid,
    submitted_at    timestamptz NOT NULL DEFAULT now(),
    accepted_by     uuid REFERENCES users (id),
    accepted_at     timestamptz,
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, mission_id)               REFERENCES missions (organization_id, id),
    FOREIGN KEY (organization_id, submitted_by_employee_id) REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, document_id)              REFERENCES documents (organization_id, id)
);
SELECT doc('mission_reports', 'Rapports de mission.');

-- ---------------------------------------------------------------- discipline et distinctions (M14)
CREATE TABLE disciplinary_cases (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    employee_id         uuid NOT NULL,
    case_number         varchar(50) NOT NULL,
    case_type           varchar(20) NOT NULL CHECK (case_type IN ('warning', 'observation', 'procedure')),
    facts               text        NOT NULL,
    facts_date          date,
    opened_at           date        NOT NULL DEFAULT CURRENT_DATE,
    reported_by         uuid REFERENCES users (id),
    status              varchar(20) NOT NULL DEFAULT 'open'
        CHECK (status IN ('open', 'hearing', 'deliberation', 'decided', 'appealed', 'closed', 'dismissed')),
    hearing_date        date,
    employee_defense    text,
    closed_at           date,
    created_at          timestamptz NOT NULL DEFAULT now(),
    updated_at          timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, case_number),
    FOREIGN KEY (organization_id, employee_id) REFERENCES employees (organization_id, id)
);
SELECT doc('disciplinary_cases', 'Dossiers disciplinaires (avertissements, observations, procédures). ACCÈS STRICTEMENT CONTRÔLÉ : permission sensible discipline.* et consultation journalisée.', '{
  "facts": "Exposé des faits reprochés.",
  "employee_defense": "Explications / moyens de défense de l''agent (droits de la défense)."}');

CREATE TABLE disciplinary_decisions (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    disciplinary_case_id uuid NOT NULL,
    sanction_type_id    uuid NOT NULL,
    decision_reference  varchar(100) NOT NULL,
    decision_date       date        NOT NULL,
    authority           varchar(150) NOT NULL,
    effective_from      date,
    effective_to        date,
    payroll_impact      boolean     NOT NULL DEFAULT false,
    decision_document_id uuid,
    created_by          uuid REFERENCES users (id),
    created_at          timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, disciplinary_case_id) REFERENCES disciplinary_cases (organization_id, id),
    FOREIGN KEY (organization_id, sanction_type_id)     REFERENCES reference_values (organization_id, id),
    FOREIGN KEY (organization_id, decision_document_id) REFERENCES documents (organization_id, id),
    CHECK (effective_to IS NULL OR effective_from IS NULL OR effective_to >= effective_from)
);
SELECT doc('disciplinary_decisions', 'Décisions et sanctions prononcées (types de sanction autorisés paramétrés dans reference_values, domaine sanction_type).', '{
  "payroll_impact": "La sanction a un effet sur la paie (ex. retenue), traité par une régularisation."}');

CREATE TABLE awards (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    employee_id     uuid NOT NULL,
    award_type_id   uuid NOT NULL,
    award_date      date        NOT NULL,
    reason          text,
    authority       varchar(150),
    decision_document_id uuid,
    created_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id)          REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, award_type_id)        REFERENCES reference_values (organization_id, id),
    FOREIGN KEY (organization_id, decision_document_id) REFERENCES documents (organization_id, id)
);
SELECT doc('awards', 'Distinctions, félicitations et récompenses.');

-- ---------------------------------------------------------------- départs et retraites (M15)
CREATE TABLE employee_exits (
    id                      uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id         uuid NOT NULL REFERENCES organizations (id),
    employee_id             uuid NOT NULL,
    exit_type               varchar(30) NOT NULL
        CHECK (exit_type IN ('resignation', 'end_of_contract', 'dismissal', 'retirement', 'death',
                             'permanent_transfer', 'other')),
    notice_date             date,
    effective_date          date        NOT NULL,
    reason                  text,
    decision_reference      varchar(100),
    decision_document_id    uuid,
    final_settlement_run_item_id uuid,
    certificate_document_id uuid,
    status                  varchar(20) NOT NULL DEFAULT 'initiated'
        CHECK (status IN ('initiated', 'validated', 'settled', 'archived', 'cancelled')),
    validated_by            uuid REFERENCES users (id),
    validated_at            timestamptz,
    archived_at             timestamptz,
    created_at              timestamptz NOT NULL DEFAULT now(),
    updated_at              timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id)                  REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, decision_document_id)         REFERENCES documents (organization_id, id),
    FOREIGN KEY (organization_id, final_settlement_run_item_id) REFERENCES payroll_run_items (organization_id, id),
    FOREIGN KEY (organization_id, certificate_document_id)      REFERENCES documents (organization_id, id),
    CHECK (status IN ('initiated', 'cancelled') OR validated_by IS NOT NULL)
);
CREATE UNIQUE INDEX employee_exits_one_active ON employee_exits (employee_id) WHERE status <> 'cancelled';
SELECT doc('employee_exits', 'Départs : démission, fin de contrat, licenciement, retraite, décès, transfert définitif. Le dossier reste consultable après clôture (RG009 v1).', '{
  "final_settlement_run_item_id": "Décompte final calculé par la paie (run_type final_settlement).",
  "certificate_document_id": "Certificat de travail / documents de sortie générés.",
  "archived_at": "Archivage du dossier (lecture seule)."}');

CREATE TABLE retirement_records (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    employee_exit_id    uuid NOT NULL,
    retirement_basis    varchar(20) NOT NULL CHECK (retirement_basis IN ('age', 'length_of_service', 'invalidity', 'early', 'other')),
    pension_file_reference varchar(100),
    pension_body        varchar(150),
    service_years       numeric(5, 2),
    rights_computation  jsonb,
    notes               text,
    created_at          timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (employee_exit_id),
    FOREIGN KEY (organization_id, employee_exit_id) REFERENCES employee_exits (organization_id, id)
);
SELECT doc('retirement_records', 'Informations propres aux mises à la retraite (dossier de pension, calcul des droits selon les règles validées).', '{
  "rights_computation": "Détail du calcul des droits (règles à valider, voir décisions ouvertes)."}');
