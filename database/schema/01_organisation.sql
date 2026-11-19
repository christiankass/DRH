-- =============================================================================
-- 01 - Domaine organisationnel et référentiels (M01, M02)
-- =============================================================================

-- ---------------------------------------------------------------- référentiels globaux
CREATE TABLE languages (
    code        locale_code PRIMARY KEY,
    name        i18n_text   NOT NULL,
    is_active   boolean     NOT NULL DEFAULT true,
    is_default  boolean     NOT NULL DEFAULT false
);
CREATE UNIQUE INDEX languages_one_default ON languages (is_default) WHERE is_default;
SELECT doc('languages', 'Langues supportées par la plateforme (fr, en).', '{
  "code": "Code ISO 639-1 de la langue.",
  "name": "Nom de la langue, traduit.",
  "is_default": "Langue par défaut de la plateforme (une seule)."}');

CREATE TABLE currencies (
    code            currency_code PRIMARY KEY,
    name            i18n_text NOT NULL,
    symbol          varchar(8),
    decimal_places  smallint  NOT NULL DEFAULT 2 CHECK (decimal_places BETWEEN 0 AND 4),
    is_active       boolean   NOT NULL DEFAULT true
);
SELECT doc('currencies', 'Devises utilisables pour la paie et les frais (ex. CDF, USD).', '{
  "code": "Code ISO 4217.",
  "decimal_places": "Nombre de décimales pour les arrondis."}');

CREATE TABLE provinces (
    id          uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    code        varchar(20) NOT NULL UNIQUE,
    name        i18n_text   NOT NULL,
    is_active   boolean     NOT NULL DEFAULT true,
    created_at  timestamptz NOT NULL DEFAULT now(),
    updated_at  timestamptz NOT NULL DEFAULT now()
);
SELECT doc('provinces', 'Provinces de la RDC (référentiel national partagé).', '{
  "code": "Code ISO 3166-2:CD de la province (ex. CD-KN). Les 26 provinces (Constitution de 2006) sont chargées par ReferenceSeeder."}');

-- ---------------------------------------------------------------- institutions
CREATE TABLE organizations (
    id                      uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    parent_organization_id  uuid REFERENCES organizations (id),
    code                    varchar(30)  NOT NULL UNIQUE,
    acronym                 varchar(30)  NOT NULL,
    name                    i18n_text    NOT NULL,
    organization_type       varchar(30)  NOT NULL
        CHECK (organization_type IN ('ministry', 'directorate', 'institute', 'emergency_center',
                                     'provincial_division', 'hospital', 'program', 'project', 'other')),
    head_office_province_id uuid REFERENCES provinces (id),
    default_locale          locale_code  NOT NULL DEFAULT 'fr' REFERENCES languages (code),
    default_currency        currency_code NOT NULL REFERENCES currencies (code),
    timezone                varchar(50)  NOT NULL DEFAULT 'Africa/Kinshasa',
    status                  varchar(20)  NOT NULL DEFAULT 'active'
        CHECK (status IN ('onboarding', 'active', 'suspended', 'archived')),
    created_at              timestamptz  NOT NULL DEFAULT now(),
    updated_at              timestamptz  NOT NULL DEFAULT now(),
    CHECK (parent_organization_id IS DISTINCT FROM id)
);
SELECT doc('organizations', 'Institutions hébergées par la plateforme (INSP, COUSP...). Racine de l''isolation multi-organisations.', '{
  "parent_organization_id": "Institution de tutelle (hiérarchie nationale), facultatif.",
  "code": "Code technique unique de l''institution.",
  "acronym": "Sigle affiché (INSP, COUSP...).",
  "name": "Dénomination officielle, bilingue.",
  "organization_type": "Nature de l''institution.",
  "default_locale": "Langue par défaut des documents et notifications de l''institution.",
  "default_currency": "Devise de paie par défaut.",
  "timezone": "Fuseau horaire de référence (Kinshasa UTC+1, Lubumbashi UTC+2...).",
  "status": "Cycle de vie de l''institution sur la plateforme."}');

CREATE TABLE organization_settings (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    key             varchar(100) NOT NULL,
    value           jsonb        NOT NULL,
    valid_from      date         NOT NULL DEFAULT CURRENT_DATE,
    valid_to        date,
    description     text,
    updated_by      uuid,
    created_at      timestamptz  NOT NULL DEFAULT now(),
    updated_at      timestamptz  NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, key, valid_from),
    CHECK (valid_to IS NULL OR valid_to >= valid_from)
);
SELECT doc('organization_settings', 'Paramètres institutionnels versionnés dans le temps (âge de retraite, règles de pointage, circuits...). Aucune valeur officielle n''est pré-remplie.', '{
  "key": "Clé du paramètre, ex. retirement.age_limit, attendance.late_tolerance_minutes.",
  "value": "Valeur JSON du paramètre.",
  "valid_from": "Début d''application.",
  "valid_to": "Fin d''application (NULL = en vigueur)."}');

CREATE TABLE sites (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    province_id     uuid REFERENCES provinces (id),
    code            varchar(30)  NOT NULL,
    name            i18n_text    NOT NULL,
    site_type       varchar(30)  NOT NULL DEFAULT 'office'
        CHECK (site_type IN ('head_office', 'provincial_office', 'office', 'laboratory',
                             'hospital', 'emergency_center', 'warehouse', 'other')),
    address         text,
    city            varchar(100),
    timezone        varchar(50),
    latitude        numeric(9, 6),
    longitude       numeric(9, 6),
    is_active       boolean      NOT NULL DEFAULT true,
    created_at      timestamptz  NOT NULL DEFAULT now(),
    updated_at      timestamptz  NOT NULL DEFAULT now(),
    deleted_at      timestamptz,
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, code)
);
SELECT doc('sites', 'Implantations géographiques d''une institution (siège, représentations provinciales, laboratoires...).', '{
  "province_id": "Province d''implantation.",
  "site_type": "Nature du site.",
  "timezone": "Fuseau propre au site si différent de celui de l''institution."}');

CREATE TABLE org_unit_types (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    code            varchar(30) NOT NULL,
    name            i18n_text   NOT NULL,
    hierarchy_level smallint    NOT NULL CHECK (hierarchy_level BETWEEN 1 AND 10),
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, code)
);
SELECT doc('org_unit_types', 'Niveaux de structure paramétrables par institution : direction générale, direction, division, département, service, bureau, cellule...', '{
  "hierarchy_level": "Rang indicatif dans l''organigramme (1 = plus haut)."}');

CREATE TABLE departments (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    parent_id           uuid,
    org_unit_type_id    uuid NOT NULL,
    site_id             uuid,
    code                varchar(30) NOT NULL,
    name                i18n_text   NOT NULL,
    short_name          varchar(50),
    valid_from          date        NOT NULL DEFAULT CURRENT_DATE,
    valid_to            date,
    created_at          timestamptz NOT NULL DEFAULT now(),
    updated_at          timestamptz NOT NULL DEFAULT now(),
    deleted_at          timestamptz,
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, code),
    FOREIGN KEY (organization_id, parent_id)        REFERENCES departments (organization_id, id),
    FOREIGN KEY (organization_id, org_unit_type_id) REFERENCES org_unit_types (organization_id, id),
    FOREIGN KEY (organization_id, site_id)          REFERENCES sites (organization_id, id),
    CHECK (parent_id IS DISTINCT FROM id),
    CHECK (valid_to IS NULL OR valid_to >= valid_from)
);
CREATE INDEX departments_parent_idx ON departments (organization_id, parent_id);
SELECT doc('departments', 'Unités organisationnelles (directions, divisions, services, bureaux) formant l''organigramme arborescent de l''institution.', '{
  "parent_id": "Unité parente (NULL = racine, ex. Direction générale).",
  "org_unit_type_id": "Niveau de l''unité (direction, service...).",
  "site_id": "Site principal de l''unité.",
  "valid_from": "Date de création de l''unité (historisation de l''organigramme).",
  "valid_to": "Date de suppression/fusion de l''unité."}');

-- Empêche les cycles dans l'organigramme.
CREATE OR REPLACE FUNCTION departments_no_cycle() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NEW.parent_id IS NOT NULL AND EXISTS (
        WITH RECURSIVE anc AS (
            SELECT d.id, d.parent_id FROM departments d WHERE d.id = NEW.parent_id
            UNION
            SELECT d.id, d.parent_id FROM departments d JOIN anc ON d.id = anc.parent_id
        ) SELECT 1 FROM anc WHERE anc.id = NEW.id
    ) THEN
        RAISE EXCEPTION 'Cycle détecté dans l''organigramme (département %)', NEW.id;
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER departments_no_cycle BEFORE INSERT OR UPDATE OF parent_id ON departments
    FOR EACH ROW EXECUTE FUNCTION departments_no_cycle();

CREATE TABLE job_categories (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    code            varchar(30) NOT NULL,
    name            i18n_text   NOT NULL,
    sort_order      smallint    NOT NULL DEFAULT 0,
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, code)
);
SELECT doc('job_categories', 'Catégories professionnelles (paramétrées selon le statut applicable à l''institution ; non pré-remplies).');

CREATE TABLE job_grades (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    job_category_id uuid,
    code            varchar(30) NOT NULL,
    name            i18n_text   NOT NULL,
    rank_order      smallint    NOT NULL DEFAULT 0,
    is_active       boolean     NOT NULL DEFAULT true,
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, code),
    FOREIGN KEY (organization_id, job_category_id) REFERENCES job_categories (organization_id, id)
);
SELECT doc('job_grades', 'Grades administratifs. Les intitulés officiels sont à fournir par chaque institution.', '{
  "job_category_id": "Catégorie professionnelle du grade.",
  "rank_order": "Ordre hiérarchique (pour promotions et tris)."}');

CREATE TABLE positions (
    id                  uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id     uuid NOT NULL REFERENCES organizations (id),
    department_id       uuid NOT NULL,
    job_grade_id        uuid,
    code                varchar(30) NOT NULL,
    title               i18n_text   NOT NULL,
    description         i18n_text,
    is_unit_head        boolean     NOT NULL DEFAULT false,
    budgeted_headcount  smallint    NOT NULL DEFAULT 1 CHECK (budgeted_headcount >= 0),
    status              varchar(20) NOT NULL DEFAULT 'active'
        CHECK (status IN ('planned', 'active', 'frozen', 'closed')),
    created_at          timestamptz NOT NULL DEFAULT now(),
    updated_at          timestamptz NOT NULL DEFAULT now(),
    deleted_at          timestamptz,
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, code),
    FOREIGN KEY (organization_id, department_id) REFERENCES departments (organization_id, id),
    FOREIGN KEY (organization_id, job_grade_id)  REFERENCES job_grades (organization_id, id)
);
SELECT doc('positions', 'Postes et fonctions budgétaires rattachés à une unité. Base de la planification des effectifs et des postes vacants.', '{
  "job_grade_id": "Grade requis ou de référence pour le poste.",
  "is_unit_head": "Le titulaire est responsable de l''unité (chef de service, directeur...).",
  "budgeted_headcount": "Nombre de titulaires prévus (postes budgétisés).",
  "status": "planned = à créer, frozen = gelé, closed = supprimé."}');

CREATE TABLE contract_types (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    code            varchar(30) NOT NULL,
    name            i18n_text   NOT NULL,
    has_end_date    boolean     NOT NULL DEFAULT false,
    is_statutory    boolean     NOT NULL DEFAULT false,
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, code)
);
SELECT doc('contract_types', 'Types d''engagement ou statuts (ex. statutaire, contractuel, consultant, stagiaire), paramétrés par institution.', '{
  "has_end_date": "Le contrat doit avoir une date de fin.",
  "is_statutory": "Agent sous statut de la fonction publique (acte de nomination plutôt que contrat)."}');

-- Valeurs de référence génériques bilingues (listes déroulantes paramétrables).
CREATE TABLE reference_values (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid REFERENCES organizations (id),
    domain          varchar(50) NOT NULL,
    code            varchar(50) NOT NULL,
    label           i18n_text   NOT NULL,
    sort_order      smallint    NOT NULL DEFAULT 0,
    is_active       boolean     NOT NULL DEFAULT true,
    metadata        jsonb       NOT NULL DEFAULT '{}'::jsonb,
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id)
);
CREATE UNIQUE INDEX reference_values_uq ON reference_values
    (COALESCE(organization_id, '00000000-0000-0000-0000-000000000000'::uuid), domain, code);
SELECT doc('reference_values', 'Listes de valeurs bilingues paramétrables (situation administrative, motifs d''absence, domaines de formation, types de sanction...). organization_id NULL = valeur nationale commune.', '{
  "organization_id": "NULL = valeur partagée par toutes les institutions.",
  "domain": "Liste concernée, ex. administrative_situation, absence_reason, training_domain, sanction_type, award_type, marital_status, id_document_type.",
  "code": "Code stable de la valeur.",
  "label": "Libellé traduit.",
  "metadata": "Attributs complémentaires propres à la liste."}');

CREATE TABLE public_holidays (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid REFERENCES organizations (id),
    province_id     uuid REFERENCES provinces (id),
    holiday_date    date        NOT NULL,
    name            i18n_text   NOT NULL,
    created_at      timestamptz NOT NULL DEFAULT now(),
    updated_at      timestamptz NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id)
);
CREATE UNIQUE INDEX public_holidays_uq ON public_holidays
    (COALESCE(organization_id, '00000000-0000-0000-0000-000000000000'::uuid),
     COALESCE(province_id, '00000000-0000-0000-0000-000000000000'::uuid), holiday_date);
SELECT doc('public_holidays', 'Jours fériés (calendrier à saisir par l''administration ; utilisés pour le calcul des congés et présences).', '{
  "organization_id": "NULL = jour férié national.",
  "province_id": "Jour férié propre à une province, facultatif."}');

CREATE TABLE currency_rates (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    organization_id uuid NOT NULL REFERENCES organizations (id),
    base_currency   currency_code NOT NULL REFERENCES currencies (code),
    quote_currency  currency_code NOT NULL REFERENCES currencies (code),
    rate            numeric(18, 6) NOT NULL CHECK (rate > 0),
    rate_date       date          NOT NULL,
    source          varchar(100),
    created_by      uuid,
    created_at      timestamptz   NOT NULL DEFAULT now(),
    UNIQUE (organization_id, id),
    UNIQUE (organization_id, base_currency, quote_currency, rate_date),
    CHECK (base_currency <> quote_currency)
);
SELECT doc('currency_rates', 'Taux de change retenus par l''institution (ex. USD -> CDF) pour la paie et les frais de mission.', '{
  "rate": "1 unité de base_currency = rate unités de quote_currency.",
  "rate_date": "Date d''effet du taux.",
  "source": "Origine du taux (BCC, décision interne...)."}');
