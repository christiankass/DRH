-- =============================================================================
-- SIGRH - MPD PostgreSQL (>= 15)
-- 00 - Fondations : extensions, domaines, contexte de session, utilitaires
-- =============================================================================
-- Conventions (voir docs/database/README.md) :
--   * Clés primaires UUID (gen_random_uuid()) ; noms de tables/colonnes en anglais
--     snake_case (conventions Laravel), documentation en français.
--   * Toute table métier porte organization_id UUID NOT NULL et une contrainte
--     UNIQUE (organization_id, id). Les clés étrangères entre tables métier sont
--     COMPOSITES (organization_id, xxx_id) : une ligne ne peut jamais référencer
--     une ligne d'une autre institution.
--   * Libellés bilingues : domaine i18n_text = jsonb {"fr": "...", "en": "..."}.
--   * Statuts techniques : codes anglais contrôlés par CHECK, traduits par l'UI.
--   * Données de référence métier (grades, types de congé, rubriques...) :
--     tables paramétrables par institution, jamais codées en dur.
-- =============================================================================

CREATE EXTENSION IF NOT EXISTS btree_gist;   -- contraintes d'exclusion (périodes)
CREATE EXTENSION IF NOT EXISTS citext;       -- emails insensibles à la casse

-- -----------------------------------------------------------------------------
-- Domaines
-- -----------------------------------------------------------------------------

-- Texte traduisible. Clés autorisées : langues supportées. Au moins une valeur
-- non vide ; le français est la langue de repli (voir decisions ouvertes D-I18N-2).
CREATE OR REPLACE FUNCTION i18n_is_valid(v jsonb) RETURNS boolean
LANGUAGE sql IMMUTABLE AS $$
    SELECT v IS NULL OR (
           jsonb_typeof(v) = 'object'
       AND (v - 'fr' - 'en') = '{}'::jsonb
       AND (COALESCE(v->>'fr', '') <> '' OR COALESCE(v->>'en', '') <> ''))
$$;

CREATE DOMAIN i18n_text AS jsonb CHECK (i18n_is_valid(VALUE));

CREATE DOMAIN locale_code AS varchar(5)
    CHECK (VALUE IN ('fr', 'en'));

CREATE DOMAIN currency_code AS char(3)
    CHECK (VALUE ~ '^[A-Z]{3}$');

CREATE DOMAIN money_amount AS numeric(18, 2);

-- -----------------------------------------------------------------------------
-- Contexte de session (positionné par Laravel au début de chaque requête/transaction)
--   SET LOCAL app.user_id          = '<uuid>';
--   SET LOCAL app.organization_ids = '{<uuid>,<uuid>}';  -- institutions autorisées
--   SET LOCAL app.platform_admin   = 'on' | 'off';        -- administration nationale
-- -----------------------------------------------------------------------------

CREATE OR REPLACE FUNCTION app_current_user_id() RETURNS uuid
LANGUAGE sql STABLE AS $$
    SELECT NULLIF(current_setting('app.user_id', true), '')::uuid
$$;

CREATE OR REPLACE FUNCTION app_current_org_ids() RETURNS uuid[]
LANGUAGE sql STABLE AS $$
    SELECT COALESCE(NULLIF(current_setting('app.organization_ids', true), '')::uuid[], '{}'::uuid[])
$$;

CREATE OR REPLACE FUNCTION app_is_platform_admin() RETURNS boolean
LANGUAGE sql STABLE AS $$
    SELECT COALESCE(NULLIF(current_setting('app.platform_admin', true), '')::boolean, false)
$$;

-- Lecture d'un libellé traduit avec repli : langue demandée -> fr -> en.
CREATE OR REPLACE FUNCTION i18n(t jsonb, lang text DEFAULT 'fr') RETURNS text
LANGUAGE sql IMMUTABLE AS $$
    SELECT COALESCE(NULLIF(t->>lang, ''), NULLIF(t->>'fr', ''), t->>'en')
$$;

-- -----------------------------------------------------------------------------
-- Utilitaire de documentation : alimente les COMMENT utilisés pour générer le
-- dictionnaire de données (database/scripts/generate_docs.sql).
-- -----------------------------------------------------------------------------
CREATE OR REPLACE FUNCTION doc(tbl text, descr text, cols jsonb DEFAULT '{}'::jsonb)
RETURNS void LANGUAGE plpgsql AS $$
DECLARE k text; v text;
BEGIN
    EXECUTE format('COMMENT ON TABLE %I IS %L', tbl, descr);
    FOR k, v IN SELECT * FROM jsonb_each_text(cols) LOOP
        EXECUTE format('COMMENT ON COLUMN %I.%I IS %L', tbl, k, v);
    END LOOP;
END $$;

-- Interdit toute modification/suppression (tables en ajout seul).
CREATE OR REPLACE FUNCTION app_forbid_change() RETURNS trigger
LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION 'Table % en ajout seul : % interdit', TG_TABLE_NAME, TG_OP
        USING ERRCODE = 'insufficient_privilege';
END $$;
