-- =============================================================================
-- 13 - Authentification complète (fin du lot L01) : vérification en deux étapes
--      (TOTP, RFC 6238), réinitialisation du mot de passe et invitations par e-mail.
--
-- Le secret TOTP et les codes de secours restent chiffrés par l'application
-- (users.mfa_secret_encrypted, users.mfa_recovery_codes_encrypted, clé APP_KEY) ;
-- les codes de secours y sont en plus hachés : ils ne sont affichés qu'une fois.
-- =============================================================================

ALTER TABLE users
    ADD COLUMN mfa_confirmed_at   timestamptz,
    ADD COLUMN mfa_last_used_step bigint;
COMMENT ON COLUMN users.mfa_confirmed_at IS 'Date d''activation de la vérification en deux étapes (code TOTP confirmé).';
COMMENT ON COLUMN users.mfa_last_used_step IS 'Dernier pas de temps TOTP accepté : un même code ne peut pas servir deux fois.';

-- Journal d'audit : nouvelle action « security » (MFA, mots de passe, invitations, verrouillage).
-- Le détail de l'événement est porté par new_values->>'event'.
ALTER TABLE audit_logs DROP CONSTRAINT audit_logs_action_check;
ALTER TABLE audit_logs ADD CONSTRAINT audit_logs_action_check
    CHECK (action IN ('create', 'update', 'delete', 'view', 'export', 'approve', 'reject',
                      'login', 'logout', 'permission_change', 'cross_org_access', 'sync', 'security'));
COMMENT ON COLUMN audit_logs.action IS 'Type d''opération. security = événement de sécurité du compte (détail dans new_values.event).';

-- Jetons à usage unique envoyés par e-mail. Seule l'empreinte SHA-256 est stockée.
CREATE TABLE user_action_tokens (
    id              uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id         uuid        NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    purpose         varchar(20) NOT NULL CHECK (purpose IN ('password_reset', 'invitation')),
    token_hash      char(64)    NOT NULL UNIQUE,
    organization_id uuid REFERENCES organizations (id),
    created_by      uuid REFERENCES users (id),
    expires_at      timestamptz NOT NULL,
    used_at         timestamptz,
    created_at      timestamptz NOT NULL DEFAULT now(),
    CHECK (expires_at > created_at)
);
CREATE INDEX user_action_tokens_user_idx ON user_action_tokens (user_id, purpose) WHERE used_at IS NULL;
SELECT doc('user_action_tokens', 'Liens à usage unique envoyés par e-mail : réinitialisation du mot de passe et invitation d''un nouveau compte. Le jeton en clair n''est jamais stocké.', '{
  "purpose": "password_reset = mot de passe oublié ; invitation = premier mot de passe d''un compte créé par un administrateur.",
  "token_hash": "Empreinte SHA-256 du jeton envoyé.",
  "organization_id": "Institution qui a invité le compte (invitation), pour la traçabilité.",
  "created_by": "Administrateur à l''origine de l''invitation.",
  "expires_at": "Fin de validité du lien.",
  "used_at": "Date d''utilisation (un lien ne sert qu''une fois)."}');

-- RLS : le compte de la session ne voit que ses propres jetons. Les jetons sont recherchés,
-- avant toute identité, par la fonction SECURITY DEFINER ci-dessous.
ALTER TABLE user_action_tokens ENABLE ROW LEVEL SECURITY;
ALTER TABLE user_action_tokens FORCE ROW LEVEL SECURITY;
CREATE POLICY user_action_tokens_own ON user_action_tokens FOR ALL
    USING (user_id = app_current_user_id() OR app_is_platform_admin())
    WITH CHECK (user_id = app_current_user_id() OR app_is_platform_admin()
                OR (organization_id = ANY (app_current_org_ids())
                    AND EXISTS (SELECT 1 FROM user_organizations uo
                                WHERE uo.user_id = user_action_tokens.user_id
                                  AND uo.organization_id = user_action_tokens.organization_id)));

-- Jeton valide (non utilisé, non expiré) : renvoie le compte concerné, sans rien d'autre.
CREATE OR REPLACE FUNCTION app_find_action_token(p_token_hash text, p_purpose text[])
RETURNS TABLE (token_id uuid, user_id uuid, purpose varchar, email citext)
LANGUAGE sql STABLE SECURITY DEFINER
SET search_path = public SET app.platform_admin = 'on' AS $$
    SELECT t.id, t.user_id, t.purpose, u.email
    FROM user_action_tokens t
    JOIN users u ON u.id = t.user_id AND u.deleted_at IS NULL
    WHERE t.token_hash = p_token_hash
      AND t.purpose = ANY (p_purpose)
      AND t.used_at IS NULL
      AND t.expires_at > now()
$$;

REVOKE ALL ON FUNCTION app_find_action_token(text, text[]) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION app_find_action_token(text, text[]) TO sigrh_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON user_action_tokens TO sigrh_app;
