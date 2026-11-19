# Architecture du backend Laravel

Étape 5 du cahier des charges (§14) : modules, modèles Eloquent, services, policies, jobs et
événements. Le backend se trouve dans [`backend/`](../../backend).

## 1. Principes

| Principe | Mise en œuvre |
|---|---|
| Monolithe modulaire (§3.1) | Une seule application Laravel, découpée en modules métier `app/Modules/<Module>` qui n'échangent que par leurs services publics et leurs événements. Un module pourra être extrait plus tard sans toucher aux autres. |
| PostgreSQL source de vérité | Les fichiers `database/schema/*.sql` restent la référence (décision D-TECH-4). Les migrations Laravel les exécutent tels quels, dans l'ordre ; aucune table n'est redéfinie avec le Schema Builder. |
| Isolation multi-organisations à deux niveaux | 1) Laravel : contexte d'institution, portée Eloquent, policies. 2) PostgreSQL : RLS forcée sur `organization_id`. La base refuse une fuite même si le code en laisse passer une. |
| Règles métier paramétrables | Aucune valeur officielle (grilles, taux, congés) dans le code : elles viennent des tables de paramétrage par institution. |
| Bilingue partout | Messages d'API, erreurs de validation, notifications et documents en français et en anglais ; libellés de référence en `i18n_text` `{fr, en}`. |
| API seulement | Laravel n'affiche aucune page : il expose `/api/v1` (REST, JSON). Next.js porte toute l'interface. |

## 2. Organisation du code

```
backend/
├── app/
│   ├── Http/Middleware/          SetLocale, ResolveOrganization, RequestId
│   ├── Models/                   modèles transverses (User)
│   ├── Modules/
│   │   ├── Core/                 socle : tenancy, i18n, audit, erreurs, santé
│   │   │   ├── Tenancy/          TenantContext, BelongsToOrganization, OrganizationScope
│   │   │   ├── I18n/             cast I18nText, résolution de langue
│   │   │   ├── Audit/            AuditLogger
│   │   │   └── Http/             HealthController
│   │   ├── Identity/   (M01)     authentification, comptes, rôles, permissions
│   │   │   ├── Http/Controllers  AuthController, MeController
│   │   │   ├── Http/Requests     LoginRequest, UpdateLocaleRequest
│   │   │   ├── Http/Resources    UserResource, MembershipResource
│   │   │   ├── Models/           Role, Permission, UserOrganization, UserRoleAssignment, LoginHistory
│   │   │   ├── Services/         AuthenticationService, PermissionResolver
│   │   │   └── Permissions.php   catalogue des permissions (codes + libellés FR/EN)
│   │   └── Organization/ (M02)   institutions, sites, organigramme
│   │       ├── Http/Controllers  OrganizationController
│   │       ├── Http/Resources    OrganizationResource
│   │       ├── Models/           Organization
│   │       └── Policies/         OrganizationPolicy
│   └── Providers/AppServiceProvider.php   enregistrement des modules, Gate::before
├── database/migrations/          exécution des fichiers SQL + tables techniques Laravel
├── database/seeders/             référentiels techniques (langues, devises, permissions, rôles système)
├── lang/{fr,en}/                 messages d'API et de validation
├── routes/api.php                routes /api/v1
└── tests/Feature/                tests sur PostgreSQL réel avec RLS
```

Chaque module suivant (Personnel, Contrats, Présences, Congés, Paie…) reprend la même forme :
`Models/`, `Services/`, `Policies/`, `Http/{Controllers,Requests,Resources}`, `Jobs/`,
`Events/`, `Listeners/`, et un fichier `routes.php` chargé par le fournisseur du module.

### Carte des modules

| Module Laravel | Modules du cahier | Tables principales | Lot |
|---|---|---|---|
| `Core` | — | contexte de session, `audit_logs`, `data_exports` | L01 (livré) |
| `Identity` | M01 | `users`, `roles`, `permissions`, `user_organizations`, `user_role_assignments`, `login_history` | L01 (livré) |
| `Organization` | M02 | `organizations`, `sites`, `departments`, `positions`, `job_grades`, `organization_settings` | L01 (lecture) puis L02 |
| `Workflow` | M01, M18 | `workflow_definitions`, `workflow_steps`, `workflow_instances`, `workflow_actions` | L02 |
| `Personnel` | M03, M16 | `people`, `employees`, `employee_contacts`, `documents`, `document_types` | L03 |
| `Career` | M05, M06 | `employment_contracts`, `employee_assignments`, `employee_grades`, `career_events` | L04 |
| `Attendance` | M07 | `work_schedules`, `attendance_events`, `attendance_adjustments`, `attendance_summaries` | L05 |
| `Leave` | M08 | `leave_types`, `leave_requests`, `leave_balance_movements` | L06 |
| `Payroll` | M09, M10 | `salary_grids`, `payroll_components`, `payroll_rules`, `payroll_runs`, `payslips`, `payment_batches` | L07, L08 |
| `Recruitment` | M04 | `recruitment_plans`, `recruitment_offers`, `candidates`, `applications` | L09 |
| `Training` | M11 | `competencies`, `training_programs`, `training_sessions`, `employee_trainings` | L10 |
| `Performance` | M12, M14 | `performance_cycles`, `performance_reviews`, `disciplinary_cases`, `awards` | L11 |
| `Mission` | M13, M15 | `missions`, `mission_expenses`, `employee_exits`, `retirement_records` | L12 |
| `Reporting` | M17 | vues `v_*` | L13 |
| `Edge` | M18 | `edge_nodes`, `attendance_devices`, `sync_batches`, `integration_logs` | L14 |

## 3. Multi-organisations : le contexte d'institution

C'est la pièce centrale du lot L01.

```mermaid
sequenceDiagram
    participant N as Next.js (serveur)
    participant M as Middlewares Laravel
    participant T as TenantContext
    participant P as PostgreSQL
    N->>M: GET /api/v1/... Authorization: Bearer, X-Organization-Id, Accept-Language
    M->>T: Sanctum : jeton valide -> setUser(user_id)
    T->>P: set_config('app.user_id', ...)
    M->>P: app_user_memberships(user_id) (SECURITY DEFINER)
    M->>M: X-Organization-Id dans les rattachements actifs ? sinon 403
    M->>T: setOrganizations([org active])
    T->>P: set_config('app.organization_ids', '{org}')
    M->>M: SetLocale (en-tête, puis langue du compte, puis fr)
    M-->>N: réponse JSON, toutes les requêtes filtrées par la RLS
```

- **`TenantContext`** (singleton par requête) mémorise l'utilisateur, l'institution active, la
  liste des institutions autorisées et le drapeau d'administration nationale, et les pousse dans
  la session PostgreSQL avec `set_config(nom, valeur, false)`. Il les réapplique si la connexion
  est rétablie, et les remet à zéro en fin de requête et en fin de job (`reset()`).
- **Portée de la session plutôt que de la transaction.** Le schéma prévoit `SET LOCAL` ; nous
  utilisons `set_config(..., false)` (portée de la session) car chaque requête PHP-FPM ouvre sa
  propre connexion et la plupart des lectures se font hors transaction. Conséquences :
  avec PgBouncer, utiliser le mode `session` ; avec Laravel Octane, le `reset()` en fin de requête
  est obligatoire (il est branché sur l'événement `RequestHandled` et le `terminate` du middleware).
  `TenantContext::runAs()` permet d'exécuter un bloc dans une autre institution (jobs, commandes).
- **Amorçage sans fuite.** Avant de connaître l'institution, l'application ne peut rien lire
  (RLS). Deux fonctions `SECURITY DEFINER`, déjà dans le schéma ou ajoutées par
  `12_laravel.sql`, couvrent ce moment : `app_find_user_for_login(email)` pour la connexion et
  `app_user_memberships(user_id)` pour la liste des institutions d'un compte. Le jeton Sanctum
  positionne `app.user_id` avant le chargement du compte (modèle `PersonalAccessToken`), ce qui suffit à la politique
  `users_read` (`id = app_current_user_id()`).
- **Choix de l'institution.** En-tête `X-Organization-Id` ; à défaut, l'institution
  `is_default` du compte, sinon la première par code. Un identifiant hors des
  rattachements actifs donne `403 organization_forbidden`.
- **Administration nationale.** `app.platform_admin = on` n'est activé que ponctuellement,
  par `TenantContext::asPlatformAdmin()` (vérification d'existence d'une institution, routes
  d'administration nationale à venir), jamais pour toute une requête métier. Un administrateur national qui consulte une
  institution dont il n'est pas membre doit fournir `X-Access-Justification` ; l'accès est
  tracé dans `audit_logs` (`cross_org_access`), comme l'exige RG014.
- **Défense en profondeur côté Eloquent.** Le trait `BelongsToOrganization` ajoute une portée
  globale `organization_id = <institution active>` et remplit `organization_id` à la création.
  Il évite les surprises (un administrateur avec plusieurs institutions ouvertes) et rend les
  requêtes explicites ; la RLS reste le verrou.

### Deux rôles PostgreSQL

| Connexion Laravel | Rôle | Usage |
|---|---|---|
| `pgsql` (défaut) | `sigrh_api`, membre de `sigrh_app`, **sans** `BYPASSRLS` | requêtes HTTP, jobs |
| `pgsql_owner` | propriétaire du schéma (`BYPASSRLS`) | `php artisan migrate --database=pgsql_owner`, seeders |

Les migrations accordent les droits de `sigrh_app` sur les tables techniques ajoutées
(`personal_access_tokens`, `jobs`…) et fixent des privilèges par défaut pour les suivantes.

## 4. Authentification (Sanctum)

- **Jetons d'accès personnels Sanctum** émis par `POST /api/v1/auth/login`. Next.js les garde
  dans un cookie `httpOnly`, `Secure`, `SameSite=Lax` côté serveur : le navigateur ne voit
  jamais le jeton (motif « backend for frontend »). Aucune dépendance au domaine partagé que
  demanderait le mode SPA par cookie de Sanctum, ce qui simplifie les déploiements Edge.
- Expiration : `SANCTUM_EXPIRATION` (8 h par défaut) et inactivité gérée par Next.js
  (déconnexion automatique, §8.10). Un jeton est révoqué à la déconnexion.
- Les identifiants sont des UUID : la table `personal_access_tokens` utilise `uuidMorphs`.
- Mot de passe : colonne `password_hash` (bcrypt ou argon2id), lue via `getAuthPassword()`.
- Verrouillage après `AUTH_MAX_FAILED_ATTEMPTS` échecs (5 par défaut) : `users.status = locked`.
  Limitation de débit `throttle:login` (5 essais par minute par couple email + IP).
- Chaque tentative est écrite dans `login_history` (ajout seul) ; chaque connexion réussie et
  chaque déconnexion dans `audit_logs`.
- Réponse identique pour un compte inconnu et un mauvais mot de passe (pas d'énumération).
- **MFA (§8.3).** La réponse de connexion indique `mfa_required` pour les comptes
  `mfa_enabled`. Le second facteur TOTP (vérification, codes de secours) est le prochain
  incrément du lot L01 ; d'ici là, un compte `mfa_enabled` ne reçoit pas de jeton.

## 5. Autorisations

- **Catalogue de permissions dans le code** (`Identity/Permissions.php`) : code
  (`employees.view`, `payroll.approve`…), module, libellés FR/EN, drapeau sensible. Le seeder le
  synchronise dans la table `permissions`.
- **Rôles configurables en base** (§10 : « non figées dans le code ») : rôles nationaux modèles
  (`organization_id NULL`) et rôles propres à une institution, associés aux permissions par
  `role_permissions`, attribués par `user_role_assignments` avec une portée
  (institution, site, unité, soi-même) et des dates de validité.
- **`PermissionResolver`** calcule, pour l'institution active, la liste des permissions du
  compte (mise en cache par requête). `Gate::before` répond à toute capacité qui est un code de
  permission ; les policies ajoutent les règles fines (portée, propriétaire, séparation des
  tâches préparateur/valideur pour la paie).
- Une permission sensible exige MFA (dès son activation) et sa consultation est journalisée
  (`audit_logs.action = view`, `is_sensitive = true`).

## 6. Modèles Eloquent

| Convention | Détail |
|---|---|
| Clés | `HasUuids` (UUID v7 générés par l'application, D-TECH-3), `$keyType = 'string'`. |
| Institution | trait `BelongsToOrganization` sur tout modèle à `organization_id NOT NULL`. |
| Libellés | cast `I18nText` : tableau `['fr' => …, 'en' => …]` ; `$model->translate('name')` applique le repli langue demandée, puis fr, puis en (comme la fonction SQL `i18n()`). |
| Dates | `timestamptz` en UTC côté base ; conversion dans le fuseau de l'institution à l'affichage. |
| Suppression | `SoftDeletes` là où la table a `deleted_at` ; tables en ajout seul (`audit_logs`, `login_history`, `workflow_actions`…) : modèles en lecture/insertion seulement. |
| Relations composites | Les clés étrangères composites `(organization_id, x_id)` se traduisent en relations Eloquent simples sur `x_id` : la portée d'institution et la RLS garantissent la cohérence. |

## 7. Services, jobs et événements (cible des lots suivants)

| Type | Exemples | Règle |
|---|---|---|
| Services | `PayrollCalculator`, `LeaveBalanceService`, `WorkflowEngine`, `AttendanceConsolidator` | Toute règle métier vit dans un service, jamais dans un contrôleur. Les écritures multi-tables passent par `DB::transaction`. |
| Jobs (Redis) | `CalculatePayrollRun`, `GeneratePayslips`, `ConsolidateAttendanceDay`, `ProcessEdgeSyncBatch`, `SendNotification`, `GenerateExport` | Chaque job porte `organization_id` et `user_id` : le middleware de job `WithTenantContext` restaure le contexte avant `handle()` et le remet à zéro après. |
| Événements | `EmployeeHired`, `LeaveRequestApproved`, `PayrollRunApproved`, `EdgeBatchReceived` | Un module réagit aux événements d'un autre plutôt que de l'appeler directement. |
| Notifications | canaux mail, base (`notifications`), SMS | Rendues dans la langue du destinataire depuis `notification_templates` (FR/EN). |
| Documents | bulletins, attestations, décisions | Générés en PDF dans la langue de l'agent (D-I18N-2), stockés dans MinIO (disque `s3`). |

## 8. Langues

- Langues supportées : `fr` (défaut, repli) et `en` (`config/sigrh.php`).
- `SetLocale` choisit : paramètre `?lang=`, puis `Accept-Language`, puis la langue du compte,
  puis celle de l'institution, puis `fr`. La réponse renvoie `Content-Language`.
- Tous les messages (`lang/fr/*.php`, `lang/en/*.php`) existent dans les deux langues ; un test
  vérifie que les deux fichiers ont les mêmes clés.
- Les champs `i18n_text` sont renvoyés complets (`{fr, en}`) **et** résolus
  (`name_display`), pour que l'interface d'administration puisse éditer les deux langues.

## 9. Erreurs et journalisation

Toutes les erreurs suivent le format décrit dans la [spécification API](03-specification-api.md#4-erreurs)
(`code` stable, `message` traduit, `errors` par champ, `request_id`). Chaque requête reçoit un
`X-Request-Id`, repris dans les journaux et dans `audit_logs.request_id`.

## 10. Exécution locale et tests

Voir [`backend/README.md`](../../backend/README.md). Les tests de fonctionnalité s'exécutent sur
un vrai PostgreSQL avec la RLS active (la connexion de test utilise le rôle applicatif, pas le
propriétaire), car un test sur SQLite ne prouverait rien sur l'isolation.
