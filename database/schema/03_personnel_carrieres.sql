-- =============================================================================
-- 03 - Personnel, documents, contrats et carrières (M03, M05, M06, M16)
-- Distinction (cahier des charges §3.4) :
--   people               = la personne physique (identité, partagée entre institutions)
--   employees            = le dossier agent (relation personne <-> institution)
--   employment_contracts = l'engagement dans l'institution
--   employee_assignments = la fonction et l'unité occupées (historisées)
-- =============================================================================

CREATE TABLE people (
    id                          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    last_name                   varchar(100) NOT NULL,
    middle_name                 varchar(100),
    first_name                  varchar(100),
    sex                         char(1)      NOT NULL CHECK (sex IN ('M', 'F')),
    birth_date                  date,
    birth_place                 varchar(150),
    nationality_code            char(2),
    id_document_type_code       varchar(50),
    id_document_number          varchar(60),
    marital_status_code         varchar(50),
    created_by_organization_id  uuid NOT NULL REFERENCES organizations (id),
    created_at                  timestamptz  NOT NULL DEFAULT now(),
    updated_at                  timestamptz  NOT NULL DEFAULT now(),
    deleted_at                  timestamptz
);
CREATE UNIQUE INDEX people_identity_document_uq ON people (id_document_type_code, id_document_number)
    WHERE id_document_number IS NOT NULL AND deleted_at IS NULL;
CREATE INDEX people_name_idx ON people (lower(last_name), lower(first_name), birth_date);
SELECT doc('people', 'Identité de la personne physique, indépendante de toute institution. Une même personne peut avoir un dossier INSP et un dossier COUSP.', '{
  "last_name": "Nom.",
  "middle_name": "Postnom.",
  "first_name": "Prénom.",
  "sex": "M ou F (état civil).",
  "nationality_code": "Code pays ISO 3166-1 alpha-2.",
  "id_document_type_code": "Type de pièce officielle (reference_values, domaine id_document_type).",
  "id_document_number": "Numéro de la pièce ; unique par type pour détecter les doublons inter-institutions.",
  "marital_status_code": "Situation matrimoniale (reference_values, domaine marital_status).",
  "created_by_organization_id": "Institution qui a créé la fiche (visibilité initiale)."}');

CREATE TABLE employees (
    id                          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id             uuid NOT NULL REFERENCES organizations (id),
    person_id                   uuid NOT NULL REFERENCES people (id),
    employee_number             varchar(50)  NOT NULL,
    administrative_number       varchar(50),
    service_card_number         varchar(50),
    hire_date                   date         NOT NULL,
    seniority_date              date,
    lifecycle_status            varchar(20)  NOT NULL DEFAULT 'pre_hire'
        CHECK (lifecycle_status IN ('pre_hire', 'active', 'suspended', 'exited')),
    administrative_situation_id uuid,
    preferred_locale            locale_code REFERENCES languages (code),
    photo_document_id           uuid,      -- FK ajoutée après documents
    exited_at                   date,
    created_by                  uuid REFERENCES users (id),
    updated_by                  uuid REFERENCES users (id),
    created_at                  timestamptz  NOT NULL DEFAULT now(),
    updated_at                  timestamptz  NOT NULL DEFAULT now(),
    deleted_at                  timestamptz,
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, employee_number),
    UNIQUE (organization_id, person_id),
    FOREIGN KEY (organization_id, administrative_situation_id) REFERENCES reference_values (organization_id, id),
    CHECK ((lifecycle_status = 'exited') = (exited_at IS NOT NULL))
);
CREATE UNIQUE INDEX employees_admin_number_uq ON employees (organization_id, administrative_number)
    WHERE administrative_number IS NOT NULL;
SELECT doc('employees', 'Dossier administratif d''un agent dans une institution : référence centrale de l''application (RG002, RG003).', '{
  "person_id": "Personne physique concernée.",
  "employee_number": "Matricule interne, unique dans l''institution (RG003).",
  "administrative_number": "Matricule administratif officiel (fonction publique), s''il existe.",
  "service_card_number": "Numéro de carte de service.",
  "hire_date": "Date d''engagement dans l''institution.",
  "seniority_date": "Date de prise en compte de l''ancienneté si différente.",
  "lifecycle_status": "Cycle de vie : pre_hire (recruté non installé), active, suspended, exited. Congé et mission sont déduits des tables dédiées.",
  "administrative_situation_id": "Situation administrative officielle (activité, détachement, disponibilité...) - reference_values.",
  "preferred_locale": "Langue des documents générés pour l''agent (bulletins, décisions). NULL = langue du compte ou de l''institution.",
  "exited_at": "Date effective de sortie."}');

ALTER TABLE user_organizations
    ADD FOREIGN KEY (organization_id, employee_id) REFERENCES employees (organization_id, id);
CREATE UNIQUE INDEX user_organizations_employee_uq ON user_organizations (employee_id) WHERE employee_id IS NOT NULL;

CREATE TABLE employee_status_history (
    id                          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id             uuid NOT NULL REFERENCES organizations (id),
    employee_id                 uuid NOT NULL,
    lifecycle_status            varchar(20) NOT NULL,
    administrative_situation_id uuid,
    start_date                  date NOT NULL,
    end_date                    date,
    reason                      text,
    decision_reference          varchar(100),
    created_by                  uuid REFERENCES users (id),
    created_at                  timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id) REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, administrative_situation_id) REFERENCES reference_values (organization_id, id),
    CHECK (end_date IS NULL OR end_date >= start_date),
    EXCLUDE USING gist (employee_id WITH =, daterange(start_date, end_date, '[]') WITH &&)
);
SELECT doc('employee_status_history', 'Historique des statuts et situations administratives (aucun chevauchement de périodes).', '{
  "decision_reference": "Référence de l''acte ayant motivé le changement."}');

CREATE TABLE employee_contacts (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    employee_id     uuid NOT NULL,
    contact_type    varchar(20) NOT NULL
        CHECK (contact_type IN ('phone', 'email', 'address', 'emergency_contact')),
    label           varchar(60),
    value           text        NOT NULL,
    contact_name    varchar(150),
    relationship    varchar(60),
    is_primary      boolean     NOT NULL DEFAULT false,
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id) REFERENCES employees (organization_id, id) ON DELETE CASCADE,
    CHECK (contact_type <> 'emergency_contact' OR contact_name IS NOT NULL)
);
SELECT doc('employee_contacts', 'Coordonnées de l''agent et personnes à contacter en cas d''urgence.', '{
  "value": "Numéro, email ou adresse.",
  "contact_name": "Nom de la personne à contacter (urgence).",
  "relationship": "Lien avec l''agent (conjoint, parent...)."}');

-- ---------------------------------------------------------------- documents (M16)
CREATE TABLE document_types (
    id                      uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id         uuid REFERENCES organizations (id),
    code                    varchar(50) NOT NULL,
    name                    i18n_text   NOT NULL,
    category                varchar(30) NOT NULL
        CHECK (category IN ('identity', 'education', 'contract', 'decision', 'payroll', 'mission',
                            'attendance', 'discipline', 'training', 'recruitment', 'other')),
    is_required_for_employee boolean    NOT NULL DEFAULT false,
    has_expiry              boolean     NOT NULL DEFAULT false,
    confidentiality         varchar(20) NOT NULL DEFAULT 'internal'
        CHECK (confidentiality IN ('public', 'internal', 'confidential', 'restricted')),
    retention_years         smallint CHECK (retention_years > 0),
    created_at              timestamptz NOT NULL DEFAULT now(),
    updated_at              timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id)
);
CREATE UNIQUE INDEX document_types_uq ON document_types
    (COALESCE(organization_id, '00000000-0000-0000-0000-000000000000'::uuid), code);
SELECT doc('document_types', 'Types de pièces (CV, pièce d''identité, diplôme, contrat, acte de nomination, décision d''affectation, photo, bulletin...).', '{
  "organization_id": "NULL = type national commun.",
  "is_required_for_employee": "Pièce obligatoire du dossier (alertes sur documents manquants).",
  "has_expiry": "La pièce a une date d''expiration (alertes de renouvellement).",
  "confidentiality": "Niveau d''accès par défaut.",
  "retention_years": "Durée de conservation (politique à valider, voir décisions ouvertes)."}');

CREATE TABLE documents (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    document_type_id    uuid NOT NULL REFERENCES document_types (id),
    employee_id         uuid,
    owner_type          varchar(60),
    owner_id            uuid,
    title               varchar(255) NOT NULL,
    language            locale_code REFERENCES languages (code),
    storage_disk        varchar(30)  NOT NULL DEFAULT 's3',
    storage_key         text         NOT NULL,
    original_filename   varchar(255),
    mime_type           varchar(100) NOT NULL,
    size_bytes          bigint       NOT NULL CHECK (size_bytes >= 0),
    checksum_sha256     char(64)     NOT NULL,
    version             integer      NOT NULL DEFAULT 1 CHECK (version > 0),
    previous_version_id uuid,
    issued_on           date,
    expires_on          date,
    confidentiality     varchar(20)  NOT NULL DEFAULT 'internal'
        CHECK (confidentiality IN ('public', 'internal', 'confidential', 'restricted')),
    is_visible_to_employee boolean   NOT NULL DEFAULT false,
    status              varchar(20)  NOT NULL DEFAULT 'active'
        CHECK (status IN ('active', 'superseded', 'archived')),
    archived_at         timestamptz,
    uploaded_by         uuid REFERENCES users (id),
    created_at          timestamptz  NOT NULL DEFAULT now(),
    updated_at          timestamptz  NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, storage_key),
    FOREIGN KEY (organization_id, employee_id)         REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, previous_version_id) REFERENCES documents (organization_id, id),
    CHECK (expires_on IS NULL OR issued_on IS NULL OR expires_on >= issued_on),
    CHECK ((owner_type IS NULL) = (owner_id IS NULL))
);
CREATE INDEX documents_employee_idx ON documents (organization_id, employee_id, document_type_id);
CREATE INDEX documents_expiry_idx   ON documents (organization_id, expires_on) WHERE expires_on IS NOT NULL AND status = 'active';
SELECT doc('documents', 'Métadonnées des fichiers stockés dans MinIO/S3 (le fichier n''est jamais en base). Versionnés et archivables. Correspond à employee_documents du cahier des charges, étendu aux autres objets.', '{
  "employee_id": "Agent concerné (classement par agent).",
  "owner_type": "Objet métier rattaché (mission, contract, payslip, disciplinary_case...) - relation polymorphe.",
  "owner_id": "Identifiant de l''objet rattaché.",
  "language": "Langue du document (fr/en) pour les documents générés.",
  "storage_key": "Chemin de l''objet dans le compartiment privé.",
  "checksum_sha256": "Empreinte d''intégrité du fichier.",
  "version": "Numéro de version ; la version précédente passe au statut superseded.",
  "previous_version_id": "Version remplacée.",
  "expires_on": "Date d''expiration (pièce d''identité, certificat...).",
  "is_visible_to_employee": "Téléchargeable depuis le portail agent."}');

ALTER TABLE employees
    ADD FOREIGN KEY (organization_id, photo_document_id) REFERENCES documents (organization_id, id);

-- ---------------------------------------------------------------- contrats (M05)
CREATE TABLE employment_contracts (
    id                      uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id         uuid NOT NULL REFERENCES organizations (id),
    employee_id             uuid NOT NULL,
    contract_type_id        uuid NOT NULL,
    reference_number        varchar(100) NOT NULL,
    start_date              date         NOT NULL,
    end_date                date,
    probation_end_date      date,
    position_id             uuid,
    job_grade_id            uuid,
    weekly_hours            numeric(5, 2) CHECK (weekly_hours > 0),
    previous_contract_id    uuid,
    signed_document_id      uuid,
    status                  varchar(20)  NOT NULL DEFAULT 'draft'
        CHECK (status IN ('draft', 'pending_approval', 'active', 'suspended', 'ended', 'terminated', 'cancelled')),
    termination_reason      text,
    approved_by             uuid REFERENCES users (id),
    approved_at             timestamptz,
    created_by              uuid REFERENCES users (id),
    created_at              timestamptz  NOT NULL DEFAULT now(),
    updated_at              timestamptz  NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, reference_number),
    FOREIGN KEY (organization_id, employee_id)          REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, contract_type_id)     REFERENCES contract_types (organization_id, id),
    FOREIGN KEY (organization_id, position_id)          REFERENCES positions (organization_id, id),
    FOREIGN KEY (organization_id, job_grade_id)         REFERENCES job_grades (organization_id, id),
    FOREIGN KEY (organization_id, previous_contract_id) REFERENCES employment_contracts (organization_id, id),
    FOREIGN KEY (organization_id, signed_document_id)   REFERENCES documents (organization_id, id),
    CHECK (end_date IS NULL OR end_date >= start_date),
    CHECK (status NOT IN ('active', 'ended', 'terminated') OR approved_at IS NOT NULL),
    -- un seul contrat actif à la fois par agent et par institution
    EXCLUDE USING gist (employee_id WITH =, daterange(start_date, end_date, '[]') WITH &&)
        WHERE (status IN ('active', 'suspended', 'ended', 'terminated'))
);
SELECT doc('employment_contracts', 'Contrats ou actes d''engagement successifs (RG004 : historisés, jamais supprimés après validation). Pas de chevauchement de contrats validés pour un même dossier.', '{
  "reference_number": "Numéro du contrat ou de l''acte.",
  "probation_end_date": "Fin de période d''essai, le cas échéant.",
  "position_id": "Poste d''engagement.",
  "job_grade_id": "Grade à l''engagement.",
  "previous_contract_id": "Contrat renouvelé (chaînage des renouvellements).",
  "signed_document_id": "Contrat signé numérisé.",
  "status": "draft -> pending_approval -> active -> ended/terminated ; cancelled avant validation uniquement."}');

-- ---------------------------------------------------------------- affectations (M06)
CREATE TABLE employee_assignments (
    id                      uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id         uuid NOT NULL REFERENCES organizations (id),
    employee_id             uuid NOT NULL,
    department_id           uuid NOT NULL,
    position_id             uuid,
    site_id                 uuid,
    supervisor_employee_id  uuid,
    function_title          i18n_text,
    is_primary              boolean     NOT NULL DEFAULT true,
    is_interim              boolean     NOT NULL DEFAULT false,
    start_date              date        NOT NULL,
    end_date                date,
    career_event_id         uuid,       -- FK ajoutée après career_events
    status                  varchar(20) NOT NULL DEFAULT 'active'
        CHECK (status IN ('planned', 'active', 'ended', 'cancelled')),
    created_by              uuid REFERENCES users (id),
    created_at              timestamptz NOT NULL DEFAULT now(),
    updated_at              timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id)            REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, department_id)          REFERENCES departments (organization_id, id),
    FOREIGN KEY (organization_id, position_id)            REFERENCES positions (organization_id, id),
    FOREIGN KEY (organization_id, site_id)                REFERENCES sites (organization_id, id),
    FOREIGN KEY (organization_id, supervisor_employee_id) REFERENCES employees (organization_id, id),
    CHECK (end_date IS NULL OR end_date >= start_date),
    CHECK (supervisor_employee_id IS DISTINCT FROM employee_id),
    -- une seule affectation principale à une date donnée (RG005)
    EXCLUDE USING gist (employee_id WITH =, daterange(start_date, end_date, '[]') WITH &&)
        WHERE (is_primary AND status <> 'cancelled')
);
CREATE INDEX employee_assignments_dept_idx ON employee_assignments (organization_id, department_id) WHERE end_date IS NULL;
SELECT doc('employee_assignments', 'Affectations historisées (RG005) : unité, poste, site, supérieur hiérarchique. L''affectation actuelle est celle dont la période couvre la date du jour (vue v_current_assignments) : l''historique n''est jamais écrasé.', '{
  "position_id": "Poste occupé.",
  "supervisor_employee_id": "Supérieur hiérarchique direct (pour les circuits de validation).",
  "function_title": "Intitulé de fonction exercée si différent du poste.",
  "is_primary": "Affectation principale (une seule à la fois) ; les secondaires couvrent intérims et cellules.",
  "is_interim": "Fonction exercée par intérim.",
  "career_event_id": "Décision (mutation, nomination...) à l''origine de l''affectation.",
  "status": "planned = future, active, ended, cancelled."}');

CREATE TABLE employee_grades (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    employee_id         uuid NOT NULL,
    job_grade_id        uuid NOT NULL,
    step                smallint CHECK (step > 0),
    start_date          date NOT NULL,
    end_date            date,
    career_event_id     uuid,
    created_at          timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id)  REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, job_grade_id) REFERENCES job_grades (organization_id, id),
    CHECK (end_date IS NULL OR end_date >= start_date),
    EXCLUDE USING gist (employee_id WITH =, daterange(start_date, end_date, '[]') WITH &&)
);
SELECT doc('employee_grades', 'Historique du grade et de l''échelon de l''agent ; utilisé par le moteur de paie pour retrouver le barème applicable à une date.', '{
  "step": "Échelon dans le grade.",
  "career_event_id": "Promotion/avancement à l''origine du changement."}');

CREATE TABLE career_events (
    id                      uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id         uuid NOT NULL REFERENCES organizations (id),
    employee_id             uuid NOT NULL,
    event_type              varchar(30) NOT NULL
        CHECK (event_type IN ('hiring', 'nomination', 'promotion', 'step_advancement', 'grade_change',
                              'function_change', 'assignment', 'transfer', 'secondment', 'suspension',
                              'reinstatement', 'contract_renewal', 'exit', 'other')),
    effective_date          date        NOT NULL,
    decision_reference      varchar(100),
    decision_date           date,
    decision_authority      varchar(150),
    decision_document_id    uuid,
    from_values             jsonb       NOT NULL DEFAULT '{}'::jsonb,
    to_values               jsonb       NOT NULL DEFAULT '{}'::jsonb,
    to_department_id        uuid,
    to_position_id          uuid,
    to_job_grade_id         uuid,
    to_site_id              uuid,
    comment                 text,
    status                  varchar(20) NOT NULL DEFAULT 'draft'
        CHECK (status IN ('draft', 'pending_approval', 'approved', 'rejected', 'applied', 'cancelled')),
    approved_by             uuid REFERENCES users (id),
    approved_at             timestamptz,
    created_by              uuid REFERENCES users (id),
    created_at              timestamptz NOT NULL DEFAULT now(),
    updated_at              timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, employee_id)          REFERENCES employees (organization_id, id),
    FOREIGN KEY (organization_id, decision_document_id) REFERENCES documents (organization_id, id),
    FOREIGN KEY (organization_id, to_department_id)     REFERENCES departments (organization_id, id),
    FOREIGN KEY (organization_id, to_position_id)       REFERENCES positions (organization_id, id),
    FOREIGN KEY (organization_id, to_job_grade_id)      REFERENCES job_grades (organization_id, id),
    FOREIGN KEY (organization_id, to_site_id)           REFERENCES sites (organization_id, id),
    -- RG005 : une mutation (ou tout acte de carrière) appliquée doit avoir été validée
    CHECK (status NOT IN ('approved', 'applied') OR (approved_by IS NOT NULL AND approved_at IS NOT NULL))
);
CREATE INDEX career_events_employee_idx ON career_events (organization_id, employee_id, effective_date);
SELECT doc('career_events', 'Historique de carrière : nominations, promotions, mutations, détachements, suspensions... Chaque acte validé alimente les affectations/grades.', '{
  "event_type": "Nature de l''acte.",
  "effective_date": "Date de prise d''effet.",
  "decision_reference": "Numéro de la décision/arrêté.",
  "decision_authority": "Autorité signataire.",
  "from_values": "Situation avant (instantané JSON : unité, poste, grade...).",
  "to_values": "Situation après (instantané JSON).",
  "to_department_id": "Nouvelle unité (mutation/affectation).",
  "to_job_grade_id": "Nouveau grade (promotion).",
  "status": "applied = répercuté dans affectations/grades."}');

ALTER TABLE employee_assignments
    ADD FOREIGN KEY (organization_id, career_event_id) REFERENCES career_events (organization_id, id);
ALTER TABLE employee_grades
    ADD FOREIGN KEY (organization_id, career_event_id) REFERENCES career_events (organization_id, id);

CREATE TABLE teams (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    department_id   uuid,
    code            varchar(30) NOT NULL,
    name            i18n_text   NOT NULL,
    team_type       varchar(30) NOT NULL
        CHECK (team_type IN ('rotation_team', 'emergency_cell', 'rapid_response', 'project', 'other')),
    is_active       boolean     NOT NULL DEFAULT true,
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, code),
    FOREIGN KEY (organization_id, department_id) REFERENCES departments (organization_id, id)
);
SELECT doc('teams', 'Équipes opérationnelles : équipes de rotation, cellules d''urgence sanitaire, équipes d''intervention rapide (COUSP).');

CREATE TABLE team_members (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    team_id         uuid NOT NULL,
    employee_id     uuid NOT NULL,
    team_role       varchar(60),
    start_date      date NOT NULL,
    end_date        date,
    availability    varchar(20) NOT NULL DEFAULT 'available'
        CHECK (availability IN ('available', 'on_call', 'unavailable', 'deployed')),
    UNIQUE (organization_id, id),
    FOREIGN KEY (organization_id, team_id)     REFERENCES teams (organization_id, id),
    FOREIGN KEY (organization_id, employee_id) REFERENCES employees (organization_id, id),
    CHECK (end_date IS NULL OR end_date >= start_date),
    EXCLUDE USING gist (team_id WITH =, employee_id WITH =, daterange(start_date, end_date, '[]') WITH &&)
);
SELECT doc('team_members', 'Membres des équipes, avec disponibilité pour la mobilisation rapide.', '{
  "availability": "available, on_call (d''astreinte), unavailable, deployed (mobilisé)."}');
