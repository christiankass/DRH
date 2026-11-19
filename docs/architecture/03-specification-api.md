# Spécification de l'API SIGRH (`/api/v1`)

Étape 7 du cahier des charges (§14) : endpoints, formats, validations et réponses.
Le contrat lisible par machine des endpoints livrés est dans [`openapi.yaml`](openapi.yaml).

## 1. Conventions générales

| Sujet | Règle |
|---|---|
| Base | `https://<hôte>/api/v1` ; une rupture de contrat ouvre `/api/v2`, `v1` reste servie pendant la transition. |
| Format | JSON UTF-8, `Content-Type: application/json`. Noms de champs en anglais `snake_case`, comme la base. |
| Identifiants | UUID (chaînes). |
| Dates | ISO 8601 : `2026-11-19` pour une date, `2026-11-19T08:30:00Z` (UTC) pour un instant. |
| Montants | Chaînes décimales (`"125000.00"`) + `currency` ISO 4217, jamais de flottants. |
| Libellés bilingues | Objet `{ "fr": "...", "en": "..." }` + champ `<nom>_display` résolu dans la langue de la requête. |
| Statuts | Codes anglais stables (`active`, `pending_approval`…), traduits par l'interface. |
| Langue | `Accept-Language: fr` ou `en` (ou `?lang=`). Réponse avec `Content-Language`. Tous les messages et erreurs sont traduits. |
| Institution | `X-Organization-Id: <uuid>` sur toute route métier (voir §3). |
| Corrélation | `X-Request-Id` accepté ou généré, renvoyé dans la réponse et dans les erreurs. |

### En-têtes

| En-tête | Sens | Obligatoire |
|---|---|---|
| `Authorization: Bearer <jeton>` | Jeton Sanctum | Toutes les routes sauf `auth/login` et `health` |
| `X-Organization-Id` | Institution active | Routes métier ; défaut : institution par défaut du compte |
| `X-Access-Justification` | Motif d'un accès national à une institution dont on n'est pas membre (tracé) | Administration nationale |
| `Idempotency-Key` | Clé client (UUID) rendant un `POST` rejouable sans effet double | Opérations financières, pointages, synchronisation Edge |
| `Accept-Language` | `fr` / `en` | Non (défaut : langue du compte, sinon `fr`) |

## 2. Réponses

**Ressource unique**

```json
{ "data": { "id": "…", "code": "INSP", "name": {"fr": "…", "en": "…"}, "name_display": "…" } }
```

**Collection paginée** (`?page=2&per_page=25`, `per_page` ≤ 100)

```json
{
  "data": [ … ],
  "meta":  { "current_page": 2, "per_page": 25, "total": 312, "last_page": 13 },
  "links": { "first": "…", "prev": "…", "next": "…", "last": "…" }
}
```

Les listes volumineuses (pointages, journaux) utilisent la pagination par curseur
(`?cursor=…`, `meta.next_cursor`).

**Filtres et tri** : `?filter[status]=active&filter[department_id]=…&sort=-hired_on,last_name&q=texte`.
Seuls les filtres et tris documentés par endpoint sont acceptés (sinon `422`).

**Inclusions** : `?include=current_assignment,current_contract` pour charger des relations
documentées.

## 3. Authentification et institution

1. `POST /auth/login` renvoie un jeton et la liste des institutions du compte.
2. Le client envoie `X-Organization-Id` choisi parmi ces institutions. Sans en-tête,
   l'institution par défaut du compte (sinon la première) est utilisée. Un identifiant hors
   liste donne `403 organization_forbidden`.
3. Toutes les données renvoyées sont filtrées par cette institution, par l'application
   **et** par PostgreSQL (RLS).
4. `POST /auth/logout` révoque le jeton.

## 4. Erreurs

Format unique, message dans la langue de la requête :

```json
{
  "error": {
    "code": "validation_failed",
    "message": "Les données envoyées sont invalides.",
    "errors": { "email": ["Le champ adresse e-mail est obligatoire."] },
    "request_id": "9f1c…"
  }
}
```

| HTTP | `code` | Cas |
|---|---|---|
| 400 | `bad_request` | Requête mal formée |
| 401 | `unauthenticated` | Jeton absent, expiré ou révoqué |
| 401 | `invalid_credentials` | Email ou mot de passe incorrect (message identique dans les deux cas) |
| 403 | `forbidden` | Permission manquante |
| 403 | `organization_forbidden` | Institution non autorisée pour ce compte |
| 403 | `organization_required` | Route métier appelée par un compte sans aucune institution active (ex. administrateur national sans rattachement ni en-tête) |
| 403 | `justification_required` | Accès national sans `X-Access-Justification` |
| 403 | `account_locked` / `account_disabled` | Compte verrouillé (trop d'échecs) ou désactivé |
| 403 | `mfa_required` | Second facteur exigé pour ce compte |
| 404 | `not_found` | Ressource absente **ou** appartenant à une autre institution (aucune distinction, pour ne rien révéler) |
| 409 | `conflict` | Conflit d'état (paie clôturée, demande déjà validée…) |
| 409 | `idempotency_conflict` | Même `Idempotency-Key` avec un contenu différent |
| 422 | `validation_failed` | Erreurs de champs (`errors`) |
| 422 | `business_rule_violation` | Règle métier (chevauchement de congés, séparation préparateur/valideur…) ; `errors.rule` porte le code de la règle (RG…) |
| 429 | `too_many_requests` | Limitation de débit ; `Retry-After` |
| 500 | `server_error` | Erreur interne (détail seulement dans les journaux, via `request_id`) |

## 5. Limitation de débit

| Groupe | Limite |
|---|---|
| `auth/login` | 5 / minute par couple email + IP, verrouillage du compte après 5 échecs consécutifs |
| API authentifiée | 120 / minute par compte |
| Exports | 10 / heure par compte |
| Synchronisation Edge | 60 / minute par serveur Edge |

## 6. Idempotence

Pour les `POST` marqués « idempotent » ci-dessous : le serveur garde la réponse associée à
`Idempotency-Key` pendant 24 h (Redis). Une même clé avec le même contenu renvoie la même
réponse (en-tête `Idempotent-Replayed: true`) ; avec un contenu différent : `409
idempotency_conflict`. Les pointages Edge sont en plus dédupliqués par leur UUID d'origine
(`INSERT … ON CONFLICT (id) DO NOTHING`).

## 7. Endpoints livrés au lot L01

| Méthode | Route | Description | Permission |
|---|---|---|---|
| GET | `/health` | État de l'API et de la base (sans authentification) | — |
| POST | `/auth/login` | Connexion, émet un jeton | — |
| POST | `/auth/logout` | Révoque le jeton courant | authentifié |
| GET | `/auth/me` | Compte, institution active, institutions disponibles, permissions | authentifié |
| PUT | `/me/locale` | Change la langue préférée (`fr`/`en`) | authentifié |
| GET | `/organizations` | Institutions accessibles au compte | authentifié |
| GET | `/organizations/{id}` | Détail de l'institution active (une autre institution : `404`) | `organizations.view` |
| GET | `/sites` | Sites de l'institution active, paginés | `organizations.view` |

### `POST /auth/login`

Corps :

```json
{ "email": "rh@insp.cd", "password": "••••••••", "device_name": "web" }
```

Validation : `email` obligatoire, format e-mail ; `password` obligatoire ; `device_name`
facultatif (≤ 100 caractères).

Réponse `200` :

```json
{
  "data": {
    "token": "1|9b6…",
    "token_type": "Bearer",
    "expires_at": "2026-11-19T17:30:00Z",
    "user": { "id": "…", "email": "rh@insp.cd", "display_name": "…", "locale": "fr", "is_platform_admin": false },
    "organizations": [
      { "id": "…", "code": "INSP", "acronym": "INSP", "name_display": "Institut National de Santé Publique", "is_default": true }
    ]
  }
}
```

Erreurs : `401 invalid_credentials`, `403 account_locked`, `403 account_disabled`,
`403 mfa_required`, `422 validation_failed`, `429 too_many_requests`.

### `GET /auth/me`

```json
{
  "data": {
    "user": { "id": "…", "email": "…", "display_name": "…", "locale": "en", "is_platform_admin": false },
    "organization": { "id": "…", "code": "INSP", "name_display": "National Institute of Public Health" },
    "organizations": [ … ],
    "permissions": ["organizations.view", "employees.view"]
  }
}
```

### `PUT /me/locale`

Corps `{ "locale": "en" }` (valeurs `fr`, `en`). Réponse `200` avec l'utilisateur mis à jour.

## 8. Catalogue cible par module (lots L02 à L14)

Ce catalogue fixe le nommage et le découpage ; le détail de chaque endpoint (corps,
validations, réponses) sera ajouté à `openapi.yaml` au lot qui le livre.
Les routes suivent la ressource REST (`index`, `store`, `show`, `update`, `destroy`) ; les
transitions d'état sont des sous-routes `POST …/{id}/<action>`.

| Module | Routes principales | Notes |
|---|---|---|
| M01 Administration | `users`, `users/{id}/roles`, `roles`, `roles/{id}/permissions`, `permissions`, `settings` | `settings` versionnés (`valid_from`) |
| M02 Organisations | `organizations`, `sites`, `departments` (`?tree=1`), `positions`, `job-grades`, `job-categories`, `reference-values/{domain}` | administration nationale : `platform/organizations` |
| M03 Personnel | `employees`, `employees/{id}`, `employees/{id}/contacts`, `employees/{id}/documents`, `employees/{id}/history`, `people/lookup` | `people/lookup` : détection de doublon sans exposer la fiche |
| M05-M06 Contrats, carrières | `contracts`, `employees/{id}/assignments`, `employees/{id}/grades`, `career-events`, `career-events/{id}/approve` | |
| M07 Présences | `attendance/events` (idempotent), `attendance/adjustments`, `attendance/adjustments/{id}/approve`, `attendance/summaries`, `schedules`, `shift-assignments` | événements bruts immuables |
| M08 Congés | `leave-types`, `leave-requests`, `leave-requests/{id}/submit`, `…/approve`, `…/reject`, `…/cancel`, `employees/{id}/leave-balances` | circuit via `workflow-instances` |
| Workflows | `workflow-definitions`, `approvals/pending`, `workflow-instances/{id}/actions` | boîte de réception des validateurs |
| M09-M10 Paie | `payroll/periods`, `payroll/runs` (idempotent), `payroll/runs/{id}/simulate`, `…/calculate`, `…/submit`, `…/approve`, `…/close`, `payroll/adjustments`, `payslips/{id}`, `payslips/{id}/pdf`, `payment-batches`, `salary-grids`, `payroll-components`, `payroll-rules` | séparation préparateur/valideur ; clôture refusée si pointages Edge non synchronisés |
| M04 Recrutement | `recruitment/plans`, `recruitment/offers`, `candidates`, `applications`, `applications/{id}/evaluations`, `applications/{id}/hire` | |
| M11 Formations | `competencies`, `training-programs`, `training-sessions`, `training-sessions/{id}/enrollments`, `training-needs` | |
| M12 Évaluations | `performance/cycles`, `performance/reviews`, `performance/reviews/{id}/submit` | |
| M13 Missions | `missions`, `missions/{id}/participants`, `missions/{id}/expenses`, `missions/{id}/report` | |
| M14 Discipline | `disciplinary-cases`, `disciplinary-cases/{id}/decisions`, `awards` | permission sensible, consultation journalisée |
| M15 Départs | `employee-exits`, `retirements/forecast` | |
| M16 Documents | `documents`, `documents/{id}/download` (URL signée MinIO, durée courte), `document-templates` | |
| M17 Reporting | `reports/workforce`, `reports/vacant-positions`, `reports/retirements`, `reports/attendance`, `exports` | exports sensibles : justification obligatoire |
| M18 Audit, Edge | `audit-logs`, `edge/sync` (idempotent, authentification du serveur Edge par jeton dédié), `edge/nodes`, `edge/nodes/{id}/status`, `integration-logs` | |
| Portail agent | `me/profile`, `me/leave-requests`, `me/attendance`, `me/payslips`, `me/trainings`, `me/evaluations`, `me/notifications` | portée `self` : uniquement le dossier lié au compte |

## 9. Documentation OpenAPI

`docs/architecture/openapi.yaml` (OpenAPI 3.1) décrit les endpoints livrés. Il est complété à
chaque lot et vérifié en CI (validation syntaxique). Les descriptions sont en français ; les
exemples montrent les deux langues.
