#!/usr/bin/env bash
# Crée une base jetable, charge le schéma SIGRH puis joue les scénarios de recette.
# Usage : PGUSER=postgres database/scripts/test.sh [nom_base]
set -euo pipefail
DB="${1:-sigrh_schema_test}"
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"

dropdb --if-exists "$DB"
createdb "$DB"
for f in "$ROOT"/database/schema/*.sql; do
  psql -X -q -v ON_ERROR_STOP=1 -d "$DB" -f "$f" -o /dev/null
done
psql -X -v ON_ERROR_STOP=1 -d "$DB" -f "$ROOT/database/tests/scenarios.sql" 2>&1 | sed 's/^psql:[^:]*:[0-9]*: NOTICE:  //'
