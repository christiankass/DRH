#!/usr/bin/env bash
# Tests du backend sur une base PostgreSQL jetable, RLS active.
#   - migrations et référentiels avec le rôle propriétaire (PGUSER, super-utilisateur ou BYPASSRLS)
#   - tests avec le rôle applicatif sigrh_api (membre de sigrh_app, soumis à la RLS)
# Usage : PGHOST=127.0.0.1 PGUSER=postgres PGPASSWORD=postgres backend/scripts/test.sh [options phpunit]
set -euo pipefail
cd "$(dirname "$0")/.."

export DB_HOST="${PGHOST:-127.0.0.1}" DB_PORT="${PGPORT:-5432}"
export DB_DATABASE="${DB_DATABASE:-sigrh_testing}"
export DB_USERNAME="${DB_USERNAME:-sigrh_api}" DB_PASSWORD="${DB_PASSWORD:-sigrh_api}"
export DB_OWNER_USERNAME="${PGUSER:-postgres}" DB_OWNER_PASSWORD="${PGPASSWORD:-}"
export APP_ENV=testing

dropdb --if-exists "$DB_DATABASE"
createdb "$DB_DATABASE"

php artisan migrate --database=pgsql_owner --force --no-interaction
php artisan db:seed --database=pgsql_owner --force --no-interaction

psql -X -q -v ON_ERROR_STOP=1 -d "$DB_DATABASE" <<SQL
DO \$\$ BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = '${DB_USERNAME}') THEN
    CREATE ROLE ${DB_USERNAME} LOGIN PASSWORD '${DB_PASSWORD}';
  END IF;
END \$\$;
GRANT sigrh_app TO ${DB_USERNAME};
SQL

php vendor/bin/phpunit "$@"
