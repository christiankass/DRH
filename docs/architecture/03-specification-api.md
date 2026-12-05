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

## 7. Endpoints livrés (lots L01 et suivants)

### 7.1 Authentification et compte (L01)

| Méthode | Route | Description | Permission |
|---|---|---|---|
| GET | `/health` | État de l'API et de la base (sans authentification) | — |
| POST | `/auth/login` | Connexion : émet un jeton, ou un défi de vérification en deux étapes | — |
| POST | `/auth/mfa/verify` | Deuxième étape : code TOTP (6 chiffres) ou code de secours | — (jeton de défi) |
| POST | `/auth/password/forgot` | Envoie un lien de réinitialisation (réponse identique que le compte existe ou non) | — |
| POST | `/auth/password/check` | Vérifie un lien (réinitialisation ou invitation) avant d'afficher le formulaire | — |
| POST | `/auth/password/reset` | Définit le nouveau mot de passe ; révoque toutes les sessions | — |
| POST | `/auth/logout` | Révoque le jeton courant | authentifié |
| GET | `/auth/me` | Compte, institution active, permissions ; `permissions_pending_mfa`, `mfa_setup_required` | authentifié |
| PUT | `/me/locale` | Change la langue préférée (`fr`/`en`) | authentifié |
| PUT | `/me/password` | Change son mot de passe (mot de passe actuel exigé) | authentifié |
| GET | `/me/mfa` | État de la vérification en deux étapes, codes de secours restants | authentifié |
| POST | `/me/mfa/setup` | Étape 1 : secret en attente + URI `otpauth://` (QR code) | authentifié |
| POST | `/me/mfa/confirm` | Étape 2 : premier code ; renvoie les codes de secours (une seule fois) | authentifié |
| POST | `/me/mfa/disable` | Désactivation : mot de passe + code | authentifié |
| POST | `/me/mfa/recovery-codes` | Régénère les codes de secours (mot de passe exigé) | authentifié |

### 7.2 Administration des comptes (L01)

| Méthode | Route | Description | Permission |
|---|---|---|---|
| GET | `/users` | Comptes de l'institution active (`search`, `status`, `role`) | `users.view` |
| POST | `/users` | Crée un compte et envoie l'invitation par e-mail | `users.manage` |
| GET/PATCH | `/users/{id}` | Détail, modification (nom, langue, statut) | `users.view` / `users.manage` |
| PUT | `/users/{id}/roles` | Remplace les rôles du compte dans l'institution (portée : institution, site, service) | `users.manage` |
| POST | `/users/{id}/unlock` | Déverrouille le compte | `users.manage` |
| POST | `/users/{id}/reset-mfa` | Réinitialise la vérification en deux étapes (téléphone perdu) | `users.manage` |
| POST | `/users/{id}/invitation` | Renvoie l'invitation | `users.manage` |
| GET | `/permissions` | Catalogue des permissions (sensibles signalées) | `users.view` ou `roles.manage` |
| GET/POST | `/roles` | Rôles nationaux (modèles, lecture seule) et rôles de l'institution ; `copy_from` | `users.view` ou `roles.manage` / `roles.manage` |
| GET/PATCH/DELETE | `/roles/{id}` | Détail, modification, suppression (refusée si attribué : `409 role_in_use`) | `users.view` ou `roles.manage` / `roles.manage` |

Règles : un administrateur ne peut ni modifier ses propres rôles ou statut
(`403 self_modification_forbidden`), ni accorder une permission qu'il ne détient pas
(`403 privilege_escalation`). Les permissions sensibles (paie, discipline, administration)
restent **inactives** tant que le compte n'a pas activé la vérification en deux étapes
(`sigrh.auth.mfa_required_for_sensitive`, activé par défaut) : elles figurent alors dans
`permissions_pending_mfa`.

### 7.3 Organisation et structure administrative (L02)

| Méthode | Route | Description | Permission |
|---|---|---|---|
| GET | `/organizations` | Institutions accessibles au compte | authentifié |
| GET | `/organizations/current` | Institution active et chiffres clés (sites, services, postes, occupation) | `organizations.view` |
| GET | `/organizations/{id}` | Détail de l'institution active (une autre institution : `404`) | `organizations.view` |
| GET | `/provinces` | Les 26 provinces de la RDC (codes ISO 3166-2:CD), triées dans la langue de la requête | authentifié |
| CRUD | `/sites` | Sites (siège, antenne, laboratoire…) | `organizations.view` / `organizations.manage` |
| CRUD | `/org-unit-types` | Types d'unités (direction, division, service…) paramétrables | idem |
| CRUD | `/departments` | Unités de l'organigramme ; `?tree=1` renvoie l'arbre | idem |
| POST | `/departments/{id}/close` | Ferme une unité à une date (historique conservé) | `organizations.manage` |
| CRUD | `/job-categories` | Catégories d'emploi | idem |
| CRUD | `/job-grades` | Grades (rang, catégorie) ; aucune grille officielle n'est imposée | idem |
| CRUD | `/positions` | Postes (unité, site, grade, effectif autorisé, occupation) | idem |
| GET/POST/PATCH | `/platform/organizations` | Création et modification des institutions | administrateur national |

Tous les libellés sont bilingues (`name: { "fr": …, "en": … }`, `name_display` dans la
langue de la requête). Erreurs propres : `409 duplicate_code` (code déjà utilisé dans
l'institution), `409 in_use` (élément référencé), `422 org_chart_cycle` (une unité ne peut
pas dépendre d'elle-même ou de ses descendants).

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

Si la vérification en deux étapes est active, la réponse `200` ne contient pas de jeton :

```json
{ "data": { "mfa_required": true, "challenge_token": "eyJpdiI6…", "expires_at": "2026-11-19T10:05:00Z" } }
```

Le client appelle alors `POST /auth/mfa/verify` avec `{ "challenge_token": "…", "code": "123456" }`
(ou un code de secours `ABCDE-12345`) et reçoit la même réponse que ci-dessus. Le défi
expire après `sigrh.auth.mfa_challenge_ttl_minutes` (5 min) ; un code TOTP ne sert qu'une fois.

Erreurs : `401 invalid_credentials`, `403 account_locked`, `403 account_disabled`,
`422 validation_failed`, `422 mfa_invalid_code`, `401 mfa_challenge_expired`, `429 too_many_requests`.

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

### 7.4 Dossiers agents, documents et paramètres (L03)

| Méthode | Route | Description | Permission |
|---|---|---|---|
| GET | `/employees` | Annuaire (`q`, `status`, `department_id`, `site_id`, `job_category_id`, `contract_type_id`, `sex`) ; les sortis sont exclus sauf `status=exited` | `employees.view` |
| GET | `/employees/lookup` | Liste légère (matricule, nom) pour les listes de choix des autres modules | `employees.view` ou gestion d'un module RH |
| POST | `/employees` | Engagement : identité (personne retrouvée par sa pièce d'identité si elle existe déjà, §3.4), dossier, matricule automatique `CODE-AAAA-00001`, statut initial, coordonnées, affectation et grade initiaux | `employees.manage` |
| GET/PATCH | `/employees/{id}` | Dossier complet (affectation, grade, contrat en cours, coordonnées, historique, pièces manquantes) ; données sensibles seulement avec `employees.view_sensitive` (consultation journalisée) | `employees.view` / `employees.manage` |
| POST | `/employees/{id}/status` | Changement de statut ou de situation administrative à une date (période précédente close la veille) | `employees.manage` |
| PUT | `/employees/{id}/account` | Rattache le compte utilisateur de l'agent (accès au portail) | `users.manage` |
| POST/PATCH/DELETE | `/employees/{id}/contacts[/{contact}]` | Coordonnées et contacts d'urgence | `employees.manage` |
| CRUD | `/document-types` | Types de pièces (nationaux en lecture seule) | `documents.view` / `documents.manage` |
| GET/POST | `/documents` | Recherche (`q`, `employee_id`, `category`, `status`, `expiring`, `owner_type`, `owner_id`) ; dépôt multipart (`file`, 20 Mo, extensions contrôlées, empreinte SHA-256) | `documents.view` / `documents.manage` |
| GET/PATCH | `/documents/{id}` | Fiche et versions précédentes ; métadonnées | idem |
| POST | `/documents/{id}/versions` | Nouvelle version (l'ancienne passe à `superseded`) | `documents.manage` |
| POST | `/documents/{id}/archive` | Archivage électronique | `documents.manage` |
| GET | `/documents/{id}/download` | Téléchargement (journalisé ; pièces confidentielles : `employees.view_sensitive`) | `documents.view` |
| GET | `/documents/missing` | Pièces obligatoires manquantes ou expirées | `documents.view` |
| GET | `/me/employee`, `/me/documents`, `/me/documents/{id}/download` | Portail agent : mon dossier et les pièces rendues visibles | authentifié, compte rattaché |
| CRUD | `/reference-values` | Listes de valeurs bilingues (`domain`) ; lecture pour tout membre de l'institution | `settings.manage` |
| GET/PUT | `/settings`, `/settings/{key}` | Paramètres versionnés de l'institution (âge de retraite, tolérances...) | `settings.manage` |
| GET/POST | `/settings/rdc-defaults` | Paramétrage de référence tiré des textes officiels de la RDC : catalogue (valeur, source, article, statut confirmé ou à vérifier) ; chargement non destructif dans l'institution (paramètres, types de congé, rubriques de paie avec règles en brouillon). Voir `docs/reglementation/regles-officielles-rdc.md` | `settings.manage` |

### 7.5 Contrats et carrières (L04)

| Méthode | Route | Description | Permission |
|---|---|---|---|
| CRUD | `/contract-types` | Types de contrats (durée déterminée ou non, statutaire) | `contracts.view` / `contracts.manage` |
| GET/POST | `/contracts` | Contrats (`employee_id`, `status`, `contract_type_id`, `expiring` selon le paramètre `contracts.expiry_warning_days`) ; création en brouillon, fin obligatoire si le type est à durée déterminée | `contracts.view` / `contracts.manage` |
| GET/PATCH/DELETE | `/contracts/{id}` | Fiche ; modification et suppression seulement en brouillon (409 `locked`) | idem |
| POST | `/contracts/{id}/{submit,approve,suspend,resume,end,terminate,cancel}` | Cycle de vie (transitions contrôlées, 409 `invalid_transition`) ; la validation clôt le contrat renouvelé la veille et refuse les chevauchements (409 `period_overlap`) | `contracts.manage`, `careers.approve` pour `approve` |
| POST | `/contracts/{id}/renew` | Renouvellement : nouveau contrat en brouillon chaîné au précédent | `contracts.manage` |
| CRUD | `/career-events` | Actes de carrière (nomination, promotion, avancement d'échelon, mutation, détachement, suspension, réintégration...) en brouillon | `careers.view` / `careers.manage` |
| POST | `/career-events/{id}/{submit,approve,reject,cancel}` | Circuit de validation ; la validation applique l'acte (affectation ou grade clos la veille et nouvelle période ouverte, statut de l'agent pour suspension et réintégration) | `careers.manage`, `careers.approve` |
| GET | `/employees/{id}/career`, `/me/career` | Situation courante et historique (affectations, grades, contrats, actes) | `careers.view` / compte rattaché |

### 7.6 Temps et présences (L05)

Les heures envoyées sans fuseau (`2026-11-04T08:00`, formulaires) sont interprétées dans le fuseau de l'institution (`organizations.timezone`) ; les horodatages sont renvoyés avec leur décalage.

| Méthode | Route | Description | Permission |
|---|---|---|---|
| CRUD | `/work-schedules`, `/work-shifts`, `/employee-schedules` | Régimes horaires (modèle hebdomadaire `pattern_mon`…`pattern_sun` = code du poste), postes, régime de référence de chaque agent | `attendance.view` / `attendance.manage` |
| CRUD | `/shift-assignments` | Planning nominatif (gardes, permanences, mobilisations) ; chevauchements refusés (409 `period_overlap`) | idem |
| CRUD | `/teams`, `/team-members`, `/public-holidays` | Équipes, membres et disponibilité ; jours fériés (nationaux en lecture seule) | idem |
| CRUD | `/attendance-devices`, `/device-enrollments` | Pointeuses et identifiants des agents dans les terminaux (aucune donnée biométrique) | idem |
| GET/POST | `/attendance-events` | Pointages bruts (`employee_id`, `from`, `to`, `validation_status`, `capture_method`) ; saisie manuelle avec `justification` obligatoire. Ni modification ni suppression (405) | `attendance.view` / `attendance.adjust` |
| POST | `/attendance-events/import` | Import CSV (`employee_number` ou `external_user_ref`, `event_type`, `occurred_at`) ; identifiants dérivés de chaque ligne : un fichier réimporté ne crée pas de doublon | `attendance.adjust` |
| POST | `/attendance-events/{id}/match`, `/attendance-events/{id}/adjust` | Rattachement d'un pointage non identifié (une seule fois) ; demande de correction d'un pointage | `attendance.adjust` |
| CRUD | `/attendance-adjustments` | Corrections (ajout, annulation, changement d'heure ou de type, excuse) | `attendance.view` / `attendance.adjust` |
| POST | `/attendance-adjustments/{id}/{approve,reject,cancel}` | Décision par une autre personne que le demandeur (403 `same_requester`) ; la validation recalcule la journée | `attendance.adjust` |
| GET | `/attendance-summaries`, `/attendance-summaries/{id}` | Journées calculées (`from`, `to`, `employee_id`, `department_id`, `day_status`, `unvalidated`) | `attendance.view` |
| POST | `/attendance-summaries/consolidate` | Calcul d'une période (62 jours au plus) pour un agent, une unité ou l'institution ; les journées verrouillées par la paie ne changent pas | `attendance.adjust` |
| POST | `/attendance-summaries/validate`, `/attendance-summaries/{id}/validate` | Validation RH des journées | `attendance.adjust` |
| GET | `/attendance-summaries/monthly?month=AAAA-MM` | Synthèse mensuelle par agent (absentéisme, ponctualité, retards, heures supplémentaires) | `attendance.view` |
| CRUD | `/absence-records`, `/overtime-records` (+ `/{id}/{approve,reject}`) | Absences (justifiée = journée excusée) ; heures supplémentaires calculées ou déclarées, à valider avant la paie | `attendance.view` / `attendance.adjust` |
| GET/POST | `/me/attendance`, `/me/attendance/check`, `/me/attendance/adjustments` | Portail agent : journées et pointages du mois, pointage Web si le paramètre `attendance.web_check_in` est actif (sinon 403 `web_check_in_disabled`), demande de correction | compte rattaché |

**Règles de calcul.** Le poste attendu vient du planning nominatif, sinon du régime de l'agent, sinon des heures par défaut des paramètres (lundi à vendredi). Le statut de la journée suit l'ordre : congé, mission, jour férié, repos, excusé, absent, pointage incomplet, retard (au-delà de la tolérance du régime ou des paramètres), présent. Les minutes travaillées vont de la première entrée à la dernière sortie, pauses pointées déduites ; les heures au-delà du temps prévu (ou travaillées un jour férié ou de repos) donnent une heure supplémentaire « calculée » à valider. Les doublons de pointage sont écartés selon `attendance.duplicate_window_seconds`.

### 7.7 Congés et circuits de validation (L06)

| Méthode | Route | Description | Permission |
|---|---|---|---|
| CRUD | `/workflow-definitions`, `/workflow-steps` | Circuits de validation par type d'objet (`leave_request` ; missions et autres objets ensuite) ; conditions (`condition_leave_type_id`, `condition_min_days`, `condition_max_days`) ; étapes ordonnées (supérieur, chef d'unité, rôle ou compte désigné ; avis ou décision) | `settings.manage` |
| GET | `/workflow/inbox` | Boîte de validation du compte connecté : objets dont il doit traiter l'étape en cours, et demandes sans circuit pour les titulaires de la permission de validation | compte connecté |
| CRUD | `/leave-types` | Types de congé et de permission paramétrables : droit annuel, report maximal, jours ouvrables ou calendaires, samedi décompté ou non, sexe éligible, ancienneté minimale, durée maximale, pièce justificative. Aucune valeur officielle n'est imposée | `leave.view` / `leave.manage` |
| CRUD | `/leave-requests` | Demandes (brouillon modifiable) ; jours décomptés automatiquement (fériés et repos exclus, demi-journées) | `leave.view` / `leave.manage` |
| POST | `/leave-requests/{id}/submit` | Contrôles (éligibilité, solde, durée, pièce, chevauchement 409 `period_overlap`) puis départ du circuit applicable | agent concerné ou `leave.manage` |
| POST | `/leave-requests/{id}/{approve,reject,return}` | Avis ou décision à l'étape en cours ; motif obligatoire pour un rejet ou un renvoi ; jamais par le demandeur (403 `same_requester`) ; l'accord final débite le solde et met à jour les présences | approbateur de l'étape ou `leave.approve` |
| POST | `/leave-requests/{id}/cancel`, `/leave-requests/{id}/interrupt` | Annulation (avant le départ si déjà accordée, avec recrédit) ; rappel anticipé (`actual_return_date`, jours non pris recrédités) | agent concerné ou `leave.manage` / `leave.manage` |
| GET | `/leave-balances` | Soldes calculés par agent, type et exercice (`year`, `employee_id`, `department_id`) | `leave.view` |
| GET/POST | `/leave-movements` | Registre des mouvements (ajout seul) ; un ajustement manuel exige un motif | `leave.view` / `leave.manage` |
| POST | `/leave-balances/grant`, `/leave-balances/carry-over` | Attribution annuelle des droits ; clôture d'exercice (report plafonné, expiration du reste) ; idempotentes | `leave.manage` |
| GET/POST | `/me/leave`, `/me/leave-requests` | Portail agent : soldes, demandes et dépôt d'une demande | compte rattaché |

**Circuit applicable.** Le circuit actif le plus récent du type d'objet dont les conditions correspondent ; sans circuit, une seule décision par un titulaire de `leave.approve`. Si l'approbateur prévu n'existe pas (supérieur absent, poste vacant), l'étape revient aux titulaires de la permission. Chaque avis ou décision est journalisé (`workflow_actions`, ajout seul) et visible sur la fiche de la demande.

### 7.8 Paie intégrée et avantages (L07)

Toutes les permissions de paie et d'avantages sont sensibles : elles ne sont actives qu'avec la vérification en deux étapes et chaque consultation est journalisée. Aucune grille, aucun taux d'impôt ou de cotisation n'est fourni par l'application (décisions D-PAIE-1 à 5) : l'institution les saisit d'après ses textes.

| Méthode | Route | Description | Permission |
|---|---|---|---|
| CRUD | `/salary-grids` (+ `/{id}/approve`, `/{id}/retire`), `/salary-scales` | Grilles versionnées et barèmes par grade et échelon ; une grille validée ne change plus et clôt la précédente de même code | `payroll.view` / `payroll.configure` |
| CRUD | `/payroll-components` | Rubriques (base, prime, indemnité, avantage en nature, retenue, cotisation salariale ou patronale, impôt) ; section du bulletin et impact sur le net déduits du type | idem |
| CRUD | `/payroll-rules` (+ `/{id}/approve`, `/{id}/retire`, `/{id}/new-version`) | Règles versionnées : `fixed_amount`, `percentage`, `grid_lookup`, `bracket_scale`, `per_unit`, `formula`, `manual_input` ; paramètres en JSON ou en champs simplifiés `param_*`, conditions `condition_*` ; validation par une autre personne que l'auteur (403 `same_requester`) | idem |
| GET | `/payroll-rule-variables` | Variables disponibles dans les formules | `payroll.view` |
| CRUD | `/currency-rates`, GET `/currencies` | Taux de change de l'institution ; devises actives | `payroll.view` / `payroll.configure` |
| CRUD | `/employee-compensations` (+ `/{id}/approve`, `/{id}/end`, `/{id}/cancel`) | Avantages et éléments individuels (M10) ; chevauchement refusé (409) ; actifs après validation par une autre personne | `benefits.view` / `benefits.manage` |
| CRUD | `/employee-payment-methods` (+ `/{id}/verify`) | Modes de paiement ; `account_number` en écriture seule, chiffré, rendu masqué | `payroll.view` / `payroll.prepare` (vérification `payroll.approve`) |
| CRUD | `/payroll-periods` (+ `/{id}/lock`, `/{id}/unlock`, `/{id}/readiness`, `/{id}/sync-waivers`) | Périodes ; contrôles avant clôture (serveurs Edge non synchronisés, corrections et heures supplémentaires en attente) ; dérogation justifiée | `payroll.prepare` (dérogation `payroll.close`) |
| CRUD | `/payroll-adjustments` (+ `/{id}/approve`, `/{id}/reject`, `/{id}/cancel`) | Régularisations sur une période ouverte, validées par une autre personne que le demandeur | `payroll.prepare` / `payroll.approve` |
| GET/POST | `/payroll-runs`, `/payroll-runs/{id}`, `/payroll-runs/{id}/items` | Exécutions ; une seule paie normale active par période (409 `run_exists`) | `payroll.view` / `payroll.prepare` |
| POST | `/payroll-runs/{id}/calculate` | Calcul ou recalcul idempotent (empreinte `inputs_checksum`, instantané des paramètres) | `payroll.prepare` |
| POST | `/payroll-runs/{id}/{submit,approve,return,reject}` | Soumission ; validations successives (`payroll.approval_levels`, 1 sans paramètre ; 2 avec les règles RDC chargées, décision du 05/12/2026), jamais par le préparateur ni deux fois par la même personne ; motif obligatoire pour un renvoi ou un rejet | `payroll.prepare` / `payroll.approve` |
| POST | `/payroll-runs/{id}/close`, `/payroll-runs/{id}/cancel` | Clôture : refusée si un serveur Edge attendu n'est pas synchronisé (409 `edge_not_synced`, RG016) ; émet les bulletins FR et EN, verrouille les présences, marque les heures supplémentaires payées et les régularisations appliquées | `payroll.close` / `payroll.prepare` |
| GET/POST | `/payroll-run-items/{id}` (+ `/exclude`, `/include`) | Bulletin détaillé (lignes figées, version de règle) ; retrait ou réintégration d'un agent avant soumission | `payroll.view` / `payroll.prepare` |
| GET | `/payslips/{id}`, `/me/payslips`, `/me/payslips/{id}` | Bulletin émis ; portail agent (bulletins publiés dans la langue de l'interface) | `payroll.view` / compte rattaché |
| POST/GET | `/payroll-runs/{id}/payment-batches`, `/payment-batches`, `/payment-batches/{id}` (+ `/approve`, `/cancel`, `/confirm`, GET `/export`) | Un lot par mode de paiement ; validation par une autre personne que le préparateur ; fichier CSV journalisé (empreinte conservée) ; retour de la banque ; une ligne n'est jamais payée deux fois | `payroll.close` |

**Calcul.** Net = Brut − Retenues − Cotisations salariales − Impôts. Les éléments individuels sans règle sont calculés d'abord, puis les règles actives à la fin de période dans leur ordre de calcul, puis les régularisations approuvées. Assiettes : codes de rubriques ou agrégats `GROSS`, `TAXABLE`, `CONTRIBUTORY`. Une règle peut être proratisée selon les jours d'absence injustifiée. Les montants en devise étrangère sont convertis au dernier taux connu. Anomalies signalées : net négatif, absence de mode de paiement, variation du net au-delà de `payroll.variation_alert_percent`, grade absent de la grille, taux de change manquant, formule invalide.

### 7.9 Recrutement (L09)

| Méthode | Route | Description | Permission |
|---|---|---|---|
| CRUD | `/recruitment-plans` (+ `/{id}/{submit,approve,close}`) | Plans annuels ; effectif cumulé des besoins retenus | `recruitment.view` / `recruitment.manage` |
| CRUD | `/recruitment-needs` (+ `/{id}/validate`, `/{id}/reject`, `/{id}/cancel`) | Besoins par unité, poste et province ; validation ou rejet (motif) par une autre personne que l'auteur (403 `same_requester`) | idem |
| CRUD | `/recruitment-offers` (+ `/{id}/{publish,close,selection,complete,cancel}`) | Offres bilingues, référence `OFF-<année>-<n°>` ; une offre liée à un besoin exige qu'il soit validé (409 `need_not_validated`) et reprend son poste et son effectif ; la publication passe le besoin « en recrutement » | idem |
| POST | `/recruitment-offers/{id}/rank` | Classement : note consolidée = moyenne des évaluations notées ramenées sur 100 ; rang par note décroissante puis date de dépôt | `recruitment.manage` |
| CRUD | `/candidates` | Identité dans `people` (retrouvée par la pièce d'identité, 409 `candidate_exists`), coordonnées, diplôme, expérience ; consentement obligatoire à la création | idem |
| CRUD | `/applications` (+ `/{id}/{shortlist,select,reject,withdraw}`) | Candidatures à une offre publiée (409 `offer_not_open`), une par candidat et par offre ; motif obligatoire pour un rejet | idem |
| POST | `/applications/{id}/hire` | Engagement d'un candidat retenu : dossier agent créé sur la même personne (sans ressaisie), coordonnées, affectation et grade, contrat en brouillon facultatif (`ENG-<matricule>`) ; jamais plus d'engagés que de postes (409 `openings_filled`) ; offre achevée et besoin pourvu une fois les postes occupés | `recruitment.manage` + `employees.manage` |
| GET | `/applications/{id}/engagement` | Données de la fiche d'engagement imprimable | `recruitment.view` |
| CRUD | `/candidate-evaluations` | Présélection, tests, entretiens ; une note fait avancer la candidature (présélectionnée, test passé, entretien passé) | idem |

### 7.10 Formations et compétences (L10)

| Méthode | Route | Description | Permission |
|---|---|---|---|
| CRUD | `/competencies` | Référentiel : compétences nationales (lecture seule) et propres à l'institution ; domaine = liste de valeurs `training_domain` | `training.view` / `training.manage` |
| CRUD | `/training-programs` | Catalogue ; compétences développées et niveau visé (`competencies: [{competency_id, target_level}]` ou `competency_id` + `target_level` pour en ajouter une) ; programme certifiant | idem |
| CRUD | `/training-sessions` (+ `/{id}/{open,start,complete,cancel}`) | Sessions : dates, lieu, modalité, formateurs, langue, coût et financement, capacité ; l'annulation annule les inscriptions | idem |
| CRUD | `/employee-trainings` (+ `/{id}/result`, `/{id}/cancel`) | Inscriptions dans la limite des places (409 `session_full`, `session_not_open`), une par agent et par session ; formations externes déclarées ; résultat (présent, réussi, échec, absent, note, avis 1 à 5) une fois la session commencée (409 `session_not_started`) | idem |
| CRUD | `/employee-certifications` (`?expiring=1&days=90`) | Certifications et attestations ; statut valide, bientôt expirée ou expirée | idem |
| GET/POST | `/employee-competencies` | Évaluations de compétences en ajout seul (niveau 1 à 5, échelle à confirmer) | idem |
| GET | `/competency-matrix` (`?department_id=&competency_id=&min_level=`) | Cartographie : dernier niveau de chaque agent en activité, couverture et niveau moyen par compétence | `training.view` |
| CRUD | `/training-needs` (+ `/{id}/{plan,address,dismiss}`) | Besoins individuels ou par unité | idem |
| GET | `/me/trainings` | Portail agent : mes formations | compte rattaché |

**Formation réussie.** Les compétences du programme sont portées au niveau visé (nouvelle ligne d'historique, jamais à la baisse) ; un programme certifiant crée l'attestation ; les besoins de l'agent sur ces compétences sont marqués traités.

### 7.11 Évaluations, discipline et distinctions (L11)

| Méthode | Route | Description | Permission |
|---|---|---|---|
| CRUD | `/performance-cycles` (+ `/{id}/{objectives,start,review,close}`) | Campagnes ; échelle propre à l'institution : `rating_scale_max` (sinon paramètre `performance.rating_scale_max`) et `rating_bands` (« CODE;seuil;libellé FR;libellé EN » par ligne) | `performance.view` / `performance.manage` |
| CRUD | `/performance-criteria` | Critères et pondération par défaut | idem |
| CRUD | `/performance-objectives` (+ `/{id}/agree`, `/{id}/assess`, `/{id}/cancel`) | Objectifs individuels ou d'unité ; valeur et taux d'atteinte | idem |
| CRUD | `/performance-reviews` (+ PUT `/{id}/scores`, `/{id}/submit`, `/{id}/finalize`) | Évaluation par le supérieur ou calibrage ; l'évaluateur n'est jamais l'agent évalué (403 `same_requester`) ; notes par critère ou objectif (`score_<type>_<id>`), note globale = moyenne pondérée, appréciation selon les seuils ; transmission avec au moins une note | idem |
| GET/POST/PUT | `/me/performance-reviews` (+ `/{id}`, PUT `/{id}/scores`, `/{id}/submit`, `/{id}/{acknowledge,contest}`) | Portail : auto-évaluation, évaluations transmises, prise de connaissance ou contestation motivée | compte rattaché |
| CRUD | `/disciplinary-cases` (+ `/{id}/hearing`, `/{id}/{deliberate,appeal,close,dismiss}`, POST `/{id}/decisions`) | Dossiers `DISC-<année>-<n°>`, consultation journalisée (données sensibles, MFA) ; une procédure exige audition puis délibération avant toute sanction (409 `hearing_required`) ; sanctions de la liste `sanction_type` de l'institution ; jamais supprimés | `discipline.view` / `discipline.manage` |
| CRUD | `/awards` | Distinctions (liste `award_type` de l'institution) | idem |

### 7.12 Missions, départs et retraites (L12)

| Méthode | Route | Description | Permission |
|---|---|---|---|
| CRUD | `/missions` (+ `/{id}/submit`, `/{id}/{approve,reject,send-back}`, `/{id}/{start,complete,close}`, `/{id}/cancel`) | Ordres `OM-<année>-<n°>` ; soumission avec au moins un participant ; circuit `mission` paramétrable (sinon décision par `missions.approve`) ; le demandeur et les participants ne valident jamais (403 `same_requester`) ; un agent déjà en mission ou en congé accordé sur la période est refusé (409 `participant_unavailable`) ; clôture avec un rapport accepté et toutes les dépenses examinées (409 `mission_report_missing`, `expenses_pending`) ; les jours de mission validée apparaissent « en mission » dans les présences | `missions.view` / `missions.manage` / `missions.approve` |
| CRUD | `/mission-participants` | Participants ; indemnité journalière et jours saisis (aucun barème codé), devise par défaut `missions.default_per_diem_currency` (sinon 422 `currency_required`) ; avance et état de justification | `missions.view` / `missions.manage` |
| CRUD | `/mission-expenses` (+ `/{id}/{accept,reject}`) | Dépenses à justifier, une fois la mission validée (409 `mission_not_approved`) | idem |
| CRUD | `/mission-reports` (+ `/{id}/accept`) | Rapports rédigés par un participant | idem |
| GET/POST | `/me/missions` (+ POST `/{id}/reports`) | Portail : mes missions et dépôt du rapport | compte rattaché |
| CRUD | `/employee-exits` (+ `/{id}/{validate,settle,archive,cancel}`) | Départs (démission, fin de contrat, licenciement, retraite, décès, mutation) ; un seul départ actif par agent (409 `exit_exists`) ; à la validation, prise d'effet à la date prévue : statut `exited`, affectation, grade et contrat clôturés ; date future appliquée par la commande quotidienne `sigrh:apply-exits` ; annulation impossible après prise d'effet (409 `exit_already_effective`) ; dossier de pension pour une retraite (base, organisme, années de service calculées) ; jamais supprimés | `exits.view` / `exits.manage` |
| GET | `/retirement-forecast?months=` | Prévisions d'après l'âge limite paramétré (`retirement.age_limit`) ; liste vide et `meta.age_limit = null` tant qu'il n'est pas saisi ; horizon par défaut : `retirement.notice_months` | `exits.view` |

### 7.13 Tableaux de bord et exports (L13)

| Méthode | Route | Description | Permission |
|---|---|---|---|
| GET | `/reports/overview` | Indicateurs clés : effectif, part des femmes, recrutés à installer, postes vacants, en congé ou en mission aujourd'hui, validations en attente, formations en cours, offres ouvertes, contrats à échéance (selon `contracts.expiry_warning_days`, `null` sans paramètre), pièces manquantes, départs de l'année | `reports.view` |
| GET | `/reports/workforce?dimension=` | Effectifs par unité, province, catégorie, type de contrat, sexe, statut (libellés dans la langue de la requête) et pyramide des âges | idem |
| GET | `/reports/positions?vacant_only=` | Postes budgétisés, occupés, vacants (`v_position_occupancy`) | idem |
| GET | `/reports/attendance?month=AAAA-MM` | Présences du mois par unité (`v_attendance_monthly`) | idem |
| GET | `/reports/retirements?years=` | Départs à la retraite prévus par année (âge limite paramétré) et départs constatés par type | idem |
| GET/POST | `/data-exports` | Registre des exports ; demande d'export (`workforce`, `positions`, `attendance`, `retirements`, `directory`) inscrite au registre et au journal d'audit ; la liste nominative (`directory`) exige un motif (422) | `reports.export` (MFA) |
| GET | `/data-exports/{id}/download` | CSV UTF-8 (« ; »), téléchargeable une fois par l'auteur dans les 15 minutes (410 `export_expired` ensuite) | idem |

Tous les chiffres viennent des vues `v_*` en `security_invoker` : ils respectent la RLS de l'institution active.

### 7.14 Audit et synchronisation Edge (L14)

| Méthode | Route | Description | Permission |
|---|---|---|---|
| GET | `/audit-logs?action=&entity_type=&entity_id=&user_id=&source=&from=&to=&sensitive_only=` | Journal d'audit de l'institution active, du plus récent au plus ancien ; chaque consultation est inscrite au journal (`view`, sensible) | `audit.view` (MFA) |
| GET/POST/PATCH/DELETE | `/edge-nodes` | Serveurs Edge par site ; création en `provisioning` ; état : retard de synchronisation, pointages à traiter, terminaux, derniers lots | `edge.manage` |
| POST | `/edge-nodes/{id}/key` | Nouvelle clé `edge_…` renvoyée une seule fois ; seule son empreinte SHA-256 est stockée, l'ancienne cesse de fonctionner (journal `security`) | idem |
| GET | `/sync-batches?edge_node_id=&status=`, `/sync-batches/{id}` | Lots reçus, compteurs (acceptés, doublons, rejetés) et motifs de rejet | idem |
| POST | `/edge/sync` | **Authentifié par la clé du serveur Edge** (`Authorization: Bearer edge_…` ou `X-Edge-Key`), pas par un compte. Corps : `batch_id` (UUID généré par l'Edge), `covers_until`, `software_version`, `events[]` (≤ 5000 : `id` UUID, `device_code`, `external_user_ref` ou `employee_number`, `event_type`, `capture_method`, `occurred_at`, `sequence`). Idempotent : un lot déjà reçu renvoie le même accusé (`replay: true`), un pointage déjà reçu est compté en doublon. Rejets : `invalid_id`, `invalid_event_type`, `invalid_capture_method`, `missing_identity`, `unknown_device`, `invalid_time` (futur au-delà de 5 min). Le premier lot active le serveur ; `last_synced_until` alimente le contrôle de clôture de paie | clé Edge |
| GET | `/edge/config` | Configuration descendante : terminaux actifs du serveur et enrôlements (badge ↔ matricule, aucune donnée biométrique), heure du serveur | clé Edge |

Erreurs : 401 `edge_unauthenticated` (clé absente ou inconnue), 403 `edge_disabled` (serveur désactivé ou retiré). Les deux routes Edge sont limitées à 60 requêtes par minute et par adresse. Chaque lot est tracé dans `audit_logs` (`action = sync`, `source = edge`).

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
