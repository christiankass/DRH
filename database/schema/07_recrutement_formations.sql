-- =============================================================================
-- 07 - Recrutement, formations et compétences (M04, M11)
-- =============================================================================

CREATE TABLE recruitment_plans (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    code            varchar(30) NOT NULL,
    name            i18n_text   NOT NULL,
    fiscal_year     smallint    NOT NULL,
    status          varchar(20) NOT NULL DEFAULT 'draft'
        CHECK (status IN ('draft', 'submitted', 'approved', 'closed')),
    approved_by     uuid REFERENCES users (id),
    approved_at     timestamptz,
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, code)
);
SELECT doc('recruitment_plans', 'Plans de recrutement (planification stratégique des effectifs).');

CREATE TABLE recruitment_needs (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    recruitment_plan_id uuid,
    department_id       uuid NOT NULL,
    position_id         uuid,
    province_id         uuid REFERENCES provinces (id),
    headcount           smallint    NOT NULL CHECK (headcount > 0),
    justification       text        NOT NULL,
    priority            varchar(10) NOT NULL DEFAULT 'medium' CHECK (priority IN ('low', 'medium', 'high', 'critical')),
    status              varchar(20) NOT NULL DEFAULT 'identified'
        CHECK (status IN ('identified', 'validated', 'rejected', 'in_recruitment', 'filled', 'cancelled')),
    validated_by        uuid REFERENCES users (id),
    validated_at        timestamptz,
    requested_by        uuid REFERENCES users (id),
    created_at          timestamptz NOT NULL DEFAULT now(),
    updated_at          timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, recruitment_plan_id) REFERENCES recruitment_plans (organization_id, id),
    FOREIGN KEY (organization_id, department_id)       REFERENCES departments (organization_id, id),
    FOREIGN KEY (organization_id, position_id)         REFERENCES positions (organization_id, id)
);
SELECT doc('recruitment_needs', 'Besoins en personnel identifiés puis validés (étapes 1-2 du workflow de recrutement).', '{
  "headcount": "Nombre de personnes à recruter.",
  "province_id": "Province du besoin (analyse des besoins par province)."}');

CREATE TABLE recruitment_offers (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    recruitment_need_id uuid,
    position_id         uuid,
    reference_number    varchar(50) NOT NULL,
    title               i18n_text   NOT NULL,
    description         i18n_text   NOT NULL,
    requirements        i18n_text,
    contract_type_id    uuid,
    site_id             uuid,
    openings            smallint    NOT NULL DEFAULT 1 CHECK (openings > 0),
    published_at        timestamptz,
    closes_at           timestamptz,
    status              varchar(20) NOT NULL DEFAULT 'draft'
        CHECK (status IN ('draft', 'published', 'closed', 'selection', 'completed', 'cancelled')),
    created_by          uuid REFERENCES users (id),
    created_at          timestamptz NOT NULL DEFAULT now(),
    updated_at          timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, reference_number),
    FOREIGN KEY (organization_id, recruitment_need_id) REFERENCES recruitment_needs (organization_id, id),
    FOREIGN KEY (organization_id, position_id)         REFERENCES positions (organization_id, id),
    FOREIGN KEY (organization_id, contract_type_id)    REFERENCES contract_types (organization_id, id),
    FOREIGN KEY (organization_id, site_id)             REFERENCES sites (organization_id, id),
    CHECK (closes_at IS NULL OR published_at IS NULL OR closes_at > published_at)
);
SELECT doc('recruitment_offers', 'Offres d''emploi publiées (texte bilingue).', '{
  "openings": "Nombre de postes ouverts."}');

CREATE TABLE candidates (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    person_id       uuid NOT NULL REFERENCES people (id),
    email           citext,
    phone           varchar(30),
    highest_degree  varchar(150),
    years_of_experience numeric(4, 1) CHECK (years_of_experience >= 0),
    cv_document_id  uuid,
    consent_given_at timestamptz,
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, person_id),
    FOREIGN KEY (organization_id, cv_document_id) REFERENCES documents (organization_id, id)
);
SELECT doc('candidates', 'Candidats d''une institution (identité dans people, réutilisée si le candidat est engagé).', '{
  "consent_given_at": "Consentement au traitement des données de candidature."}');

CREATE TABLE applications (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    recruitment_offer_id uuid NOT NULL,
    candidate_id        uuid NOT NULL,
    submitted_at        timestamptz NOT NULL DEFAULT now(),
    status              varchar(20) NOT NULL DEFAULT 'received'
        CHECK (status IN ('received', 'shortlisted', 'rejected', 'tested', 'interviewed', 'ranked',
                          'selected', 'hired', 'withdrawn')),
    total_score         numeric(6, 2),
    final_rank          smallint CHECK (final_rank > 0),
    decision_by         uuid REFERENCES users (id),
    decision_at         timestamptz,
    hired_employee_id   uuid,
    created_at          timestamptz NOT NULL DEFAULT now(),
    updated_at          timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (recruitment_offer_id, candidate_id),
    FOREIGN KEY (organization_id, recruitment_offer_id) REFERENCES recruitment_offers (organization_id, id),
    FOREIGN KEY (organization_id, candidate_id)         REFERENCES candidates (organization_id, id),
    FOREIGN KEY (organization_id, hired_employee_id)    REFERENCES employees (organization_id, id),
    CHECK (status <> 'hired' OR hired_employee_id IS NOT NULL)
);
SELECT doc('applications', 'Candidatures à une offre, de la réception à l''engagement (création automatique du dossier agent).', '{
  "total_score": "Note consolidée des évaluations.",
  "final_rank": "Classement final.",
  "hired_employee_id": "Dossier agent créé à l''engagement."}');

CREATE TABLE candidate_evaluations (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    application_id  uuid NOT NULL,
    evaluation_type varchar(20) NOT NULL CHECK (evaluation_type IN ('screening', 'written_test', 'practical_test', 'interview')),
    scheduled_at    timestamptz,
    evaluator_user_id uuid REFERENCES users (id),
    score           numeric(6, 2),
    max_score       numeric(6, 2),
    comment         text,
    evaluated_at    timestamptz,
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, application_id) REFERENCES applications (organization_id, id),
    CHECK (score IS NULL OR max_score IS NULL OR score <= max_score)
);
SELECT doc('candidate_evaluations', 'Présélection, tests et entretiens des candidats.');

-- ---------------------------------------------------------------- compétences et formations
CREATE TABLE competencies (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid REFERENCES organizations (id),
    code            varchar(50) NOT NULL,
    name            i18n_text   NOT NULL,
    domain_code     varchar(50),
    description     i18n_text,
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id)
);
CREATE UNIQUE INDEX competencies_uq ON competencies
    (COALESCE(organization_id, '00000000-0000-0000-0000-000000000000'::uuid), code);
SELECT doc('competencies', 'Référentiel des compétences (épidémiologie, surveillance, PCI, laboratoire, gestion des urgences, données sanitaires, cybersécurité...). NULL = référentiel national.', '{
  "domain_code": "Domaine (reference_values, domaine training_domain)."}');

CREATE TABLE employee_competencies (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    employee_id     uuid NOT NULL,
    competency_id   uuid NOT NULL REFERENCES competencies (id),
    level           smallint    NOT NULL CHECK (level BETWEEN 1 AND 5),
    source          varchar(20) NOT NULL CHECK (source IN ('self', 'supervisor', 'training', 'certification', 'evaluation')),
    assessed_at     date        NOT NULL DEFAULT CURRENT_DATE,
    assessed_by     uuid REFERENCES users (id),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id) REFERENCES employees (organization_id, id)
);
SELECT doc('employee_competencies', 'Compétences évaluées des agents (historique conservé : une ligne par évaluation).', '{
  "level": "Niveau de maîtrise de 1 (notions) à 5 (expert) - échelle à confirmer."}');

CREATE TABLE training_programs (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    code            varchar(30) NOT NULL,
    title           i18n_text   NOT NULL,
    description     i18n_text,
    domain_code     varchar(50),
    duration_hours  numeric(6, 1) CHECK (duration_hours > 0),
    is_certifying   boolean     NOT NULL DEFAULT false,
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, code)
);
SELECT doc('training_programs', 'Catalogue des programmes de formation.');

CREATE TABLE training_program_competencies (
    training_program_id uuid NOT NULL REFERENCES training_programs (id) ON DELETE CASCADE,
    competency_id       uuid NOT NULL REFERENCES competencies (id),
    target_level        smallint CHECK (target_level BETWEEN 1 AND 5),
    PRIMARY KEY (training_program_id, competency_id)
);
SELECT doc('training_program_competencies', 'Compétences développées par un programme (N-N).');

CREATE TABLE training_sessions (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    training_program_id uuid NOT NULL,
    code                varchar(30) NOT NULL,
    start_date          date        NOT NULL,
    end_date            date        NOT NULL,
    location            varchar(200),
    site_id             uuid,
    delivery_mode       varchar(20) NOT NULL DEFAULT 'onsite' CHECK (delivery_mode IN ('onsite', 'online', 'hybrid')),
    provider_name       varchar(200),
    trainer_names       text,
    trainer_employee_id uuid,
    capacity            smallint CHECK (capacity > 0),
    language            locale_code REFERENCES languages (code),
    cost_amount         money_amount,
    cost_currency       currency_code REFERENCES currencies (code),
    funding_source      varchar(150),
    status              varchar(20) NOT NULL DEFAULT 'planned'
        CHECK (status IN ('planned', 'open', 'in_progress', 'completed', 'cancelled')),
    created_at          timestamptz NOT NULL DEFAULT now(),
    updated_at          timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, code),
    FOREIGN KEY (organization_id, training_program_id) REFERENCES training_programs (organization_id, id),
    FOREIGN KEY (organization_id, site_id)             REFERENCES sites (organization_id, id),
    FOREIGN KEY (organization_id, trainer_employee_id) REFERENCES employees (organization_id, id),
    CHECK (end_date >= start_date)
);
SELECT doc('training_sessions', 'Sessions planifiées d''un programme (formateurs, lieu, langue, coût, bailleur).', '{
  "trainer_names": "Formateurs externes.",
  "trainer_employee_id": "Formateur interne.",
  "language": "Langue de la formation.",
  "funding_source": "Financement (budget propre, partenaire...)."}');

CREATE TABLE employee_trainings (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    employee_id         uuid NOT NULL,
    training_session_id uuid,
    external_title      varchar(255),
    external_provider   varchar(200),
    start_date          date,
    end_date            date,
    status              varchar(20) NOT NULL DEFAULT 'registered'
        CHECK (status IN ('nominated', 'registered', 'attended', 'completed', 'failed', 'absent', 'cancelled')),
    score               numeric(6, 2),
    evaluation_rating   smallint CHECK (evaluation_rating BETWEEN 1 AND 5),
    evaluation_comment  text,
    certificate_document_id uuid,
    created_at          timestamptz NOT NULL DEFAULT now(),
    updated_at          timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id)             REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, training_session_id)     REFERENCES training_sessions (organization_id, id),
    FOREIGN KEY (organization_id, certificate_document_id) REFERENCES documents (organization_id, id),
    CHECK (training_session_id IS NOT NULL OR external_title IS NOT NULL)
);
CREATE UNIQUE INDEX employee_trainings_session_uq ON employee_trainings (training_session_id, employee_id)
    WHERE training_session_id IS NOT NULL;
SELECT doc('employee_trainings', 'Participation des agents aux formations internes, ou formations externes déclarées (historique de formation).', '{
  "external_title": "Intitulé si formation suivie hors catalogue.",
  "evaluation_rating": "Évaluation de la formation par le participant.",
  "certificate_document_id": "Attestation ou certificat obtenu."}');

CREATE TABLE employee_certifications (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    employee_id     uuid NOT NULL,
    name            varchar(255) NOT NULL,
    issuer          varchar(200),
    certificate_number varchar(100),
    issued_on       date,
    expires_on      date,
    document_id     uuid,
    employee_training_id uuid,
    created_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id)          REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, document_id)          REFERENCES documents (organization_id, id),
    FOREIGN KEY (organization_id, employee_training_id) REFERENCES employee_trainings (organization_id, id),
    CHECK (expires_on IS NULL OR issued_on IS NULL OR expires_on >= issued_on)
);
SELECT doc('employee_certifications', 'Diplômes professionnels, certifications et attestations avec dates d''expiration (alertes de renouvellement).');

CREATE TABLE training_needs (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    employee_id     uuid,
    department_id   uuid,
    competency_id   uuid REFERENCES competencies (id),
    description     text        NOT NULL,
    priority        varchar(10) NOT NULL DEFAULT 'medium' CHECK (priority IN ('low', 'medium', 'high', 'critical')),
    source          varchar(20) NOT NULL CHECK (source IN ('evaluation', 'supervisor', 'self', 'strategic_plan')),
    status          varchar(20) NOT NULL DEFAULT 'identified'
        CHECK (status IN ('identified', 'planned', 'addressed', 'dismissed')),
    created_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id)   REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, department_id) REFERENCES departments (organization_id, id),
    CHECK (employee_id IS NOT NULL OR department_id IS NOT NULL)
);
SELECT doc('training_needs', 'Besoins en formation identifiés (individuels ou par unité).');
