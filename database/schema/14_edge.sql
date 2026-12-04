-- =============================================================================
-- 14 - Synchronisation Edge (lot L14).
--
-- Un serveur Edge s'authentifie par une clé propre (jamais un compte utilisateur) : seule
-- l'empreinte SHA-256 de la clé est stockée (edge_nodes.auth_key_fingerprint). Avant de
-- connaître l'institution, l'API retrouve le serveur par cette empreinte grâce à une fonction
-- d'amorçage, sur le modèle de app_find_user_for_login.
-- =============================================================================

CREATE POLICY edge_nodes_bootstrap ON edge_nodes FOR SELECT USING (app_is_platform_admin());

CREATE OR REPLACE FUNCTION app_find_edge_node(p_fingerprint text)
RETURNS TABLE (id uuid, organization_id uuid, status varchar)
LANGUAGE sql STABLE SECURITY DEFINER
SET search_path = public SET app.platform_admin = 'on' AS $$
    SELECT n.id, n.organization_id, n.status FROM edge_nodes n WHERE n.auth_key_fingerprint = p_fingerprint
$$;
COMMENT ON FUNCTION app_find_edge_node(text) IS 'Serveur Edge correspondant à une empreinte de clé (authentification de la synchronisation).';

REVOKE ALL ON FUNCTION app_find_edge_node(text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION app_find_edge_node(text) TO sigrh_app;
