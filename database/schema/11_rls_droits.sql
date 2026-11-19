-- =============================================================================
-- 11 - Row Level Security et rôle applicatif (RG014 : accès inter-institutions
--      interdits par défaut, T02).
--
-- Mode d'emploi côté Laravel (middleware, au début de chaque transaction) :
--   SET LOCAL app.user_id          = '<uuid utilisateur>';
--   SET LOCAL app.organization_ids = '{<uuid>}';   -- institution active
--   SET LOCAL app.platform_admin   = 'off';
-- Un administrateur national qui consulte plusieurs institutions reçoit la liste
-- explicite de ces institutions ; l'accès est tracé (audit_logs.action = 'cross_org_access').
-- Il n'existe AUCUN contournement implicite de l'isolation pour les données métier.
--
-- Les migrations et seeders s'exécutent avec un rôle propriétaire disposant de BYPASSRLS
-- (ou superutilisateur) ; l'application s'exécute avec un rôle membre de sigrh_app.
-- =============================================================================

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'sigrh_app') THEN
        CREATE ROLE sigrh_app NOLOGIN;
    END IF;
END $$;

GRANT USAGE ON SCHEMA public TO sigrh_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO sigrh_app;
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO sigrh_app;
GRANT EXECUTE ON ALL FUNCTIONS IN SCHEMA public TO sigrh_app;
-- Journaux en ajout seul : pas de modification même au niveau des privilèges.
REVOKE UPDATE, DELETE ON audit_logs, login_history, workflow_actions, payroll_approvals,
                         leave_balance_movements FROM sigrh_app;

-- ---------------------------------------------------------------- tables métier (organization_id)
DO $$
DECLARE r record;
    special text[] := ARRAY['audit_logs', 'login_history', 'integration_logs'];
BEGIN
    FOR r IN
        SELECT c.table_name, c.is_nullable = 'YES' AS nullable
        FROM information_schema.columns c
        JOIN information_schema.tables t ON t.table_schema = c.table_schema AND t.table_name = c.table_name
        WHERE c.table_schema = 'public' AND c.column_name = 'organization_id'
          AND t.table_type = 'BASE TABLE' AND NOT c.table_name = ANY (special)
    LOOP
        EXECUTE format('ALTER TABLE %I ENABLE ROW LEVEL SECURITY', r.table_name);
        EXECUTE format('ALTER TABLE %I FORCE ROW LEVEL SECURITY', r.table_name);
        IF NOT r.nullable THEN
            -- isolation stricte
            EXECUTE format($p$CREATE POLICY tenant_isolation ON %I
                USING (organization_id = ANY (app_current_org_ids()))
                WITH CHECK (organization_id = ANY (app_current_org_ids()))$p$, r.table_name);
        ELSE
            -- référentiels mixtes : lignes nationales (NULL) lisibles par tous,
            -- modifiables par l'administration nationale uniquement
            EXECUTE format($p$CREATE POLICY tenant_read ON %I FOR SELECT
                USING (organization_id IS NULL OR organization_id = ANY (app_current_org_ids()))$p$, r.table_name);
            EXECUTE format($p$CREATE POLICY tenant_write ON %I FOR ALL
                USING (organization_id = ANY (app_current_org_ids())
                       OR (organization_id IS NULL AND app_is_platform_admin()))
                WITH CHECK (organization_id = ANY (app_current_org_ids())
                       OR (organization_id IS NULL AND app_is_platform_admin()))$p$, r.table_name);
        END IF;
    END LOOP;
END $$;

-- ---------------------------------------------------------------- journaux
ALTER TABLE audit_logs ENABLE ROW LEVEL SECURITY;
ALTER TABLE audit_logs FORCE ROW LEVEL SECURITY;
CREATE POLICY audit_insert ON audit_logs FOR INSERT WITH CHECK (true);
CREATE POLICY audit_read ON audit_logs FOR SELECT
    USING (organization_id = ANY (app_current_org_ids()) OR app_is_platform_admin());

ALTER TABLE login_history ENABLE ROW LEVEL SECURITY;
ALTER TABLE login_history FORCE ROW LEVEL SECURITY;
CREATE POLICY login_insert ON login_history FOR INSERT WITH CHECK (true);
CREATE POLICY login_read ON login_history FOR SELECT
    USING (user_id = app_current_user_id() OR organization_id = ANY (app_current_org_ids()) OR app_is_platform_admin());

ALTER TABLE integration_logs ENABLE ROW LEVEL SECURITY;
ALTER TABLE integration_logs FORCE ROW LEVEL SECURITY;
CREATE POLICY integration_rw ON integration_logs FOR ALL
    USING (organization_id = ANY (app_current_org_ids()) OR app_is_platform_admin())
    WITH CHECK (organization_id = ANY (app_current_org_ids()) OR app_is_platform_admin());

-- ---------------------------------------------------------------- référentiels globaux
DO $$
DECLARE t text;
BEGIN
    FOREACH t IN ARRAY ARRAY['languages', 'currencies', 'provinces', 'permissions'] LOOP
        EXECUTE format('ALTER TABLE %I ENABLE ROW LEVEL SECURITY', t);
        EXECUTE format('ALTER TABLE %I FORCE ROW LEVEL SECURITY', t);
        EXECUTE format('CREATE POLICY global_read ON %I FOR SELECT USING (true)', t);
        EXECUTE format('CREATE POLICY global_write ON %I FOR ALL USING (app_is_platform_admin()) WITH CHECK (app_is_platform_admin())', t);
    END LOOP;
END $$;

-- ---------------------------------------------------------------- institutions
ALTER TABLE organizations ENABLE ROW LEVEL SECURITY;
ALTER TABLE organizations FORCE ROW LEVEL SECURITY;
CREATE POLICY organizations_read ON organizations FOR SELECT
    USING (id = ANY (app_current_org_ids()) OR app_is_platform_admin());
CREATE POLICY organizations_write ON organizations FOR ALL
    USING (app_is_platform_admin()) WITH CHECK (app_is_platform_admin());

-- ---------------------------------------------------------------- personnes (partagées)
-- Une personne est visible si elle a un dossier agent ou candidat dans une institution
-- autorisée, ou si elle a été créée par l'une d'elles.
ALTER TABLE people ENABLE ROW LEVEL SECURITY;
ALTER TABLE people FORCE ROW LEVEL SECURITY;
CREATE POLICY people_read ON people FOR SELECT USING (
    app_is_platform_admin()
    OR created_by_organization_id = ANY (app_current_org_ids())
    OR EXISTS (SELECT 1 FROM employees e  WHERE e.person_id = people.id)
    OR EXISTS (SELECT 1 FROM candidates c WHERE c.person_id = people.id));
CREATE POLICY people_insert ON people FOR INSERT
    WITH CHECK (created_by_organization_id = ANY (app_current_org_ids()) OR app_is_platform_admin());
CREATE POLICY people_update ON people FOR UPDATE USING (
    app_is_platform_admin()
    OR created_by_organization_id = ANY (app_current_org_ids())
    OR EXISTS (SELECT 1 FROM employees e WHERE e.person_id = people.id));
-- pas de politique DELETE : suppression physique impossible pour l'application.

-- ---------------------------------------------------------------- comptes utilisateurs
ALTER TABLE users ENABLE ROW LEVEL SECURITY;
ALTER TABLE users FORCE ROW LEVEL SECURITY;
CREATE POLICY users_read ON users FOR SELECT USING (
    app_is_platform_admin() OR id = app_current_user_id()
    OR EXISTS (SELECT 1 FROM user_organizations uo WHERE uo.user_id = users.id));
CREATE POLICY users_insert ON users FOR INSERT
    WITH CHECK (app_is_platform_admin() OR cardinality(app_current_org_ids()) > 0);
CREATE POLICY users_update ON users FOR UPDATE USING (
    app_is_platform_admin() OR id = app_current_user_id()
    OR EXISTS (SELECT 1 FROM user_organizations uo WHERE uo.user_id = users.id));

ALTER TABLE role_permissions ENABLE ROW LEVEL SECURITY;
ALTER TABLE role_permissions FORCE ROW LEVEL SECURITY;
CREATE POLICY role_permissions_read ON role_permissions FOR SELECT
    USING (EXISTS (SELECT 1 FROM roles r WHERE r.id = role_permissions.role_id));
CREATE POLICY role_permissions_write ON role_permissions FOR ALL
    USING (EXISTS (SELECT 1 FROM roles r WHERE r.id = role_permissions.role_id
                   AND (r.organization_id = ANY (app_current_org_ids()) OR app_is_platform_admin())))
    WITH CHECK (EXISTS (SELECT 1 FROM roles r WHERE r.id = role_permissions.role_id
                   AND (r.organization_id = ANY (app_current_org_ids()) OR app_is_platform_admin())));

ALTER TABLE training_program_competencies ENABLE ROW LEVEL SECURITY;
ALTER TABLE training_program_competencies FORCE ROW LEVEL SECURITY;
CREATE POLICY tpc_isolation ON training_program_competencies
    USING (EXISTS (SELECT 1 FROM training_programs tp WHERE tp.id = training_program_competencies.training_program_id))
    WITH CHECK (EXISTS (SELECT 1 FROM training_programs tp WHERE tp.id = training_program_competencies.training_program_id));

-- ---------------------------------------------------------------- fonctions d'amorçage
-- Connexion : lecture du compte AVANT que le contexte d'institution soit connu.
CREATE OR REPLACE FUNCTION app_find_user_for_login(p_email text)
RETURNS TABLE (id uuid, password_hash varchar, status varchar, mfa_enabled boolean, locale varchar,
               is_platform_admin boolean, organization_ids uuid[])
LANGUAGE sql STABLE SECURITY DEFINER
SET search_path = public SET app.platform_admin = 'on' AS $$
    SELECT u.id, u.password_hash, u.status, u.mfa_enabled, u.locale, u.is_platform_admin,
           ARRAY(SELECT uo.organization_id FROM user_organizations uo
                 WHERE uo.user_id = u.id AND uo.status = 'active'
                   AND uo.valid_from <= CURRENT_DATE AND (uo.valid_to IS NULL OR uo.valid_to >= CURRENT_DATE))
    FROM users u
    WHERE u.email = p_email::citext AND u.deleted_at IS NULL
$$;
-- La politique de user_organizations filtre par app.organization_ids : on l'ouvre
-- dans ce seul contexte via une politique dédiée à la fonction d'amorçage.
CREATE POLICY user_organizations_login ON user_organizations FOR SELECT USING (app_is_platform_admin());

-- Détection des doublons d'identité entre institutions sans exposer la fiche.
CREATE OR REPLACE FUNCTION app_find_person_by_identity(p_doc_type text, p_doc_number text)
RETURNS uuid LANGUAGE sql STABLE SECURITY DEFINER
SET search_path = public SET app.platform_admin = 'on' AS $$
    SELECT id FROM people
    WHERE id_document_type_code = p_doc_type AND id_document_number = p_doc_number AND deleted_at IS NULL
$$;

REVOKE ALL ON FUNCTION app_find_user_for_login(text) FROM PUBLIC;
REVOKE ALL ON FUNCTION app_find_person_by_identity(text, text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION app_find_user_for_login(text), app_find_person_by_identity(text, text) TO sigrh_app;

-- Le helper de documentation n'est pas destiné à l'application.
REVOKE EXECUTE ON FUNCTION doc(text, text, jsonb) FROM sigrh_app, PUBLIC;
