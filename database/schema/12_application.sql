-- =============================================================================
-- 12 - Fonctions d'amorçage complémentaires pour l'application Laravel (lot L01)
--
-- Le middleware d'institution doit connaître les rattachements du compte connecté
-- AVANT de positionner app.organization_ids. La politique RLS de user_organizations
-- filtrant par institution, cette lecture passe par une fonction SECURITY DEFINER
-- limitée au compte de la session (app.user_id) : elle ne révèle rien d'un autre compte.
-- =============================================================================

CREATE OR REPLACE FUNCTION app_current_user_memberships()
RETURNS TABLE (organization_id uuid, code varchar, acronym varchar, name jsonb,
               organization_type varchar, default_locale varchar, is_default boolean, employee_id uuid)
LANGUAGE sql STABLE SECURITY DEFINER
SET search_path = public SET app.platform_admin = 'on' AS $$
    SELECT o.id, o.code, o.acronym, o.name::jsonb, o.organization_type, o.default_locale,
           uo.is_default, uo.employee_id
    FROM user_organizations uo
    JOIN organizations o ON o.id = uo.organization_id
    WHERE uo.user_id = app_current_user_id()
      AND uo.status = 'active'
      AND uo.valid_from <= CURRENT_DATE AND (uo.valid_to IS NULL OR uo.valid_to >= CURRENT_DATE)
      AND o.status IN ('onboarding', 'active')
    ORDER BY uo.is_default DESC, o.code
$$;

REVOKE ALL ON FUNCTION app_current_user_memberships() FROM PUBLIC;
GRANT EXECUTE ON FUNCTION app_current_user_memberships() TO sigrh_app;

-- Les tables techniques créées ensuite par Laravel (jetons, files d'attente...) et les
-- prochaines migrations héritent des droits du rôle applicatif.
ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO sigrh_app;
ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO sigrh_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO sigrh_app;
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO sigrh_app;
-- Réappliquer les restrictions d'ajout seul (le GRANT global ci-dessus les rouvrirait).
REVOKE UPDATE, DELETE ON audit_logs, login_history, workflow_actions, payroll_approvals,
                         leave_balance_movements FROM sigrh_app;
