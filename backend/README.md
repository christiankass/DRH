# SIGRH — API Laravel

API REST `/api/v1` du SIGRH (lot L01 : socle technique, authentification Sanctum,
multi-organisations avec RLS PostgreSQL, français et anglais). Architecture :
[docs/architecture/01-backend-laravel.md](../docs/architecture/01-backend-laravel.md).

## Prérequis

PHP 8.3 (extensions `pdo_pgsql`, `intl`, `mbstring`, `redis`), Composer, PostgreSQL 15 ou plus, Redis.

## Démarrage local

```bash
cp .env.example .env && php artisan key:generate
composer install
# Base : un rôle propriétaire (migrations) et un rôle applicatif sans BYPASSRLS
createdb sigrh
php artisan migrate --database=pgsql_owner
php artisan db:seed --database=pgsql_owner      # référentiels + démo si APP_ENV=local
psql sigrh -c "CREATE ROLE sigrh_api LOGIN PASSWORD '…' IN ROLE sigrh_app"
php artisan serve
```

Comptes de démonstration (APP_ENV=local, mot de passe `DEMO_PASSWORD`) :
`admin@sigrh.test` (administrateur national), `drh@insp.test` (Directeur RH, INSP et COUSP),
`agent@cousp.test` (agent COUSP).

Repartir d'une base vide : `php artisan migrate:fresh --database=pgsql_owner --drop-views --drop-types`.

## Tests

```bash
PGHOST=127.0.0.1 PGUSER=postgres PGPASSWORD=… scripts/test.sh
```

Le script crée une base jetable, la migre avec le rôle propriétaire puis lance PHPUnit avec le
rôle applicatif `sigrh_api`, pour que la RLS soit réellement active pendant les tests.

## Repères

| Où | Quoi |
|---|---|
| `app/Modules/Core/Tenancy` | `TenantContext` (contexte PostgreSQL), `BelongsToOrganization` |
| `app/Http/Middleware` | `ResolveOrganization`, `SetLocale`, `AssignRequestId`, `ResetTenantContext` |
| `app/Modules/Identity` | connexion, permissions (`Permissions.php`), rôles |
| `app/Modules/Organization` | institutions et sites |
| `database/migrations` | exécutent `../database/schema/*.sql` (source de vérité) |
| `lang/{fr,en}` | messages d'API et de validation, mêmes clés dans les deux langues |
