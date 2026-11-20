#!/bin/sh
# Rôles PostgreSQL de développement : propriétaire du schéma et rôle applicatif soumis à la RLS.
# Le rôle sigrh_app (droits) est créé par les migrations ; sigrh_api y est rattaché ensuite.
set -e
psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" <<SQL
CREATE ROLE sigrh_owner LOGIN PASSWORD '${SIGRH_OWNER_PASSWORD}' BYPASSRLS;
ALTER DATABASE ${POSTGRES_DB} OWNER TO sigrh_owner;
ALTER SCHEMA public OWNER TO sigrh_owner;
CREATE ROLE sigrh_app NOLOGIN;
CREATE ROLE sigrh_api LOGIN PASSWORD '${SIGRH_API_PASSWORD}' IN ROLE sigrh_app;
CREATE EXTENSION IF NOT EXISTS btree_gist;
CREATE EXTENSION IF NOT EXISTS citext;
-- Les fonctions SECURITY DEFINER fixent app.platform_admin (SET dans la définition) :
-- PostgreSQL 15+ exige ce droit pour un propriétaire non super-utilisateur.
GRANT SET ON PARAMETER app.platform_admin TO sigrh_owner;
SQL
