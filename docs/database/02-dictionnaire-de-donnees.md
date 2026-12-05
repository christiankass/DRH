# Dictionnaire de données SIGRH

> Fichier GÉNÉRÉ par `database/scripts/generate_docs.py` à partir du schéma PostgreSQL
> (`database/schema/*.sql`) et de ses commentaires. Ne pas modifier à la main.

105 tables, 1310 colonnes. Légende : **PK** clé primaire, **FK** clé étrangère,
**NN** obligatoire. Les types `i18n_text` sont des objets JSON `{"fr": "…", "en": "…"}`.
Une table marquée 🔒 est protégée par la Row Level Security (isolation par institution).

## Sommaire

- **Domaine organisationnel et référentiels (M01, M02)** : [`languages`](#languages), [`currencies`](#currencies), [`provinces`](#provinces), [`organizations`](#organizations), [`organization_settings`](#organization_settings), [`sites`](#sites), [`org_unit_types`](#org_unit_types), [`departments`](#departments), [`job_categories`](#job_categories), [`job_grades`](#job_grades), [`positions`](#positions), [`contract_types`](#contract_types), [`reference_values`](#reference_values), [`public_holidays`](#public_holidays), [`currency_rates`](#currency_rates)
- **Sécurité, habilitations et workflows de validation (M01, M18)** : [`users`](#users), [`permissions`](#permissions), [`roles`](#roles), [`role_permissions`](#role_permissions), [`user_organizations`](#user_organizations), [`user_role_assignments`](#user_role_assignments), [`login_history`](#login_history), [`workflow_definitions`](#workflow_definitions), [`workflow_steps`](#workflow_steps), [`workflow_instances`](#workflow_instances), [`workflow_actions`](#workflow_actions)
- **Personnel, documents, contrats et carrières (M03, M05, M06, M16)** : [`people`](#people), [`employees`](#employees), [`employee_status_history`](#employee_status_history), [`employee_contacts`](#employee_contacts), [`document_types`](#document_types), [`documents`](#documents), [`employment_contracts`](#employment_contracts), [`employee_assignments`](#employee_assignments), [`employee_grades`](#employee_grades), [`career_events`](#career_events), [`teams`](#teams), [`team_members`](#team_members)
- **Temps de travail, pointage hybride et synchronisation Cloud-Edge (M07, M18)** : [`work_schedules`](#work_schedules), [`work_shifts`](#work_shifts), [`employee_schedules`](#employee_schedules), [`shift_assignments`](#shift_assignments), [`edge_nodes`](#edge_nodes), [`attendance_devices`](#attendance_devices), [`employee_device_enrollments`](#employee_device_enrollments), [`sync_batches`](#sync_batches), [`attendance_events`](#attendance_events), [`attendance_adjustments`](#attendance_adjustments), [`attendance_summaries`](#attendance_summaries), [`absence_records`](#absence_records), [`overtime_records`](#overtime_records)
- **Congés et permissions (M08)** : [`leave_types`](#leave_types), [`leave_requests`](#leave_requests), [`leave_balance_movements`](#leave_balance_movements), [`leave_balances`](#leave_balances)
- **Paie intégrée et avantages (M09, M10)** : [`salary_grids`](#salary_grids), [`salary_scales`](#salary_scales), [`payroll_components`](#payroll_components), [`payroll_rules`](#payroll_rules), [`employee_compensations`](#employee_compensations), [`employee_payment_methods`](#employee_payment_methods), [`payroll_periods`](#payroll_periods), [`payroll_runs`](#payroll_runs), [`payroll_run_items`](#payroll_run_items), [`payroll_calculations`](#payroll_calculations), [`payroll_adjustments`](#payroll_adjustments), [`payroll_approvals`](#payroll_approvals), [`payslips`](#payslips), [`payroll_sync_waivers`](#payroll_sync_waivers), [`payment_batches`](#payment_batches), [`payment_records`](#payment_records)
- **Recrutement, formations et compétences (M04, M11)** : [`recruitment_plans`](#recruitment_plans), [`recruitment_needs`](#recruitment_needs), [`recruitment_offers`](#recruitment_offers), [`candidates`](#candidates), [`applications`](#applications), [`candidate_evaluations`](#candidate_evaluations), [`competencies`](#competencies), [`employee_competencies`](#employee_competencies), [`training_programs`](#training_programs), [`training_program_competencies`](#training_program_competencies), [`training_sessions`](#training_sessions), [`employee_trainings`](#employee_trainings), [`employee_certifications`](#employee_certifications), [`training_needs`](#training_needs)
- **Évaluations, missions, discipline et distinctions, départs et retraites** : [`performance_cycles`](#performance_cycles), [`performance_criteria`](#performance_criteria), [`performance_objectives`](#performance_objectives), [`performance_reviews`](#performance_reviews), [`performance_review_scores`](#performance_review_scores), [`missions`](#missions), [`mission_participants`](#mission_participants), [`mission_expenses`](#mission_expenses), [`mission_reports`](#mission_reports), [`disciplinary_cases`](#disciplinary_cases), [`disciplinary_decisions`](#disciplinary_decisions), [`awards`](#awards), [`employee_exits`](#employee_exits), [`retirement_records`](#retirement_records)
- **Notifications, modèles de documents bilingues, audit, exports, intégrations** : [`notification_templates`](#notification_templates), [`notifications`](#notifications), [`document_templates`](#document_templates), [`audit_logs`](#audit_logs), [`data_exports`](#data_exports), [`integration_logs`](#integration_logs)
- **Vues de lecture (reporting M17, portail, contrôles).** : [`v_current_assignments`](#v_current_assignments), [`v_employee_directory`](#v_employee_directory), [`v_workforce_stats`](#v_workforce_stats), [`v_position_occupancy`](#v_position_occupancy), [`v_retirement_forecast`](#v_retirement_forecast), [`v_attendance_monthly`](#v_attendance_monthly), [`v_edge_sync_status`](#v_edge_sync_status), [`v_payroll_period_readiness`](#v_payroll_period_readiness), [`v_missing_required_documents`](#v_missing_required_documents)
- **Authentification complète (fin du lot L01) : vérification en deux étapes** : [`user_action_tokens`](#user_action_tokens)

## Domaine organisationnel et référentiels (M01, M02)

### languages

*Table 🔒* — Langues supportées par la plateforme (fr, en).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `code` | locale_code | PK | oui |  | Code ISO 639-1 de la langue. |
| `name` | i18n_text |  | oui |  | Nom de la langue, traduit. |
| `is_active` | boolean |  | oui | true |  |
| `is_default` | boolean |  | oui | false | Langue par défaut de la plateforme (une seule). |

<details><summary>Contraintes, index et déclencheurs</summary>

- Index : `CREATE UNIQUE INDEX languages_one_default ON languages (is_default) WHERE is_default`
- Politiques RLS : `global_read`, `global_write`

</details>

### currencies

*Table 🔒* — Devises utilisables pour la paie et les frais (ex. CDF, USD).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `code` | currency_code | PK | oui |  | Code ISO 4217. |
| `name` | i18n_text |  | oui |  | Libellé bilingue {fr, en}. |
| `symbol` | varchar(8) |  |  |  |  |
| `decimal_places` | smallint |  | oui | 2 | Nombre de décimales pour les arrondis. |
| `is_active` | boolean |  | oui | true |  |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((decimal_places >= 0) AND (decimal_places <= 4)))`
- Politiques RLS : `global_read`, `global_write`

</details>

### provinces

*Table 🔒* — Provinces de la RDC (référentiel national partagé).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `code` | varchar(20) |  | oui |  | Code ISO 3166-2:CD de la province (ex. CD-KN). Les 26 provinces (Constitution de 2006) sont chargées par ReferenceSeeder. |
| `name` | i18n_text |  | oui |  | Libellé bilingue {fr, en}. |
| `is_active` | boolean |  | oui | true |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Unicité : `UNIQUE (code)`
- Politiques RLS : `global_read`, `global_write`

</details>

### organizations

*Table 🔒* — Institutions hébergées par la plateforme (INSP, COUSP...). Racine de l'isolation multi-organisations.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `parent_organization_id` | uuid | FK → `organizations` |  |  | Institution de tutelle (hiérarchie nationale), facultatif. |
| `code` | varchar(30) |  | oui |  | Code technique unique de l'institution. |
| `acronym` | varchar(30) |  | oui |  | Sigle affiché (INSP, COUSP...). |
| `name` | i18n_text |  | oui |  | Dénomination officielle, bilingue. |
| `organization_type` | varchar(30) |  | oui |  | Nature de l'institution. |
| `head_office_province_id` | uuid | FK → `provinces` |  |  |  |
| `default_locale` | locale_code | FK → `languages` | oui | 'fr' | Langue par défaut des documents et notifications de l'institution. |
| `default_currency` | currency_code | FK → `currencies` | oui |  | Devise de paie par défaut. |
| `timezone` | varchar(50) |  | oui | 'Africa/Kinshasa' | Fuseau horaire de référence (Kinshasa UTC+1, Lubumbashi UTC+2...). |
| `status` | varchar(20) |  | oui | 'active' | Cycle de vie de l'institution sur la plateforme. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((parent_organization_id IS DISTINCT FROM id))`
- Contrôle : `CHECK (organization_type IN ('ministry', 'directorate', 'institute', 'emergency_center', 'provincial_division', 'hospital', 'program', 'project', 'other'))`
- Contrôle : `CHECK (status IN ('onboarding', 'active', 'suspended', 'archived'))`
- Unicité : `UNIQUE (code)`
- Politiques RLS : `organizations_read`, `organizations_write`

</details>

### organization_settings

*Table 🔒* — Paramètres institutionnels versionnés dans le temps (âge de retraite, règles de pointage, circuits...). Aucune valeur officielle n'est pré-remplie.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `key` | varchar(100) |  | oui |  | Clé du paramètre, ex. retirement.age_limit, attendance.late_tolerance_minutes. |
| `value` | jsonb |  | oui |  | Valeur JSON du paramètre. |
| `valid_from` | date |  | oui | CURRENT_DATE | Début d'application. |
| `valid_to` | date |  |  |  | Fin d'application (NULL = en vigueur). |
| `description` | text |  |  |  |  |
| `updated_by` | uuid |  |  |  | Utilisateur auteur de la dernière modification. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((valid_to IS NULL) OR (valid_to >= valid_from)))`
- Unicité : `UNIQUE (organization_id, id)`
- Unicité : `UNIQUE (organization_id, key, valid_from)`
- Déclencheurs : `organization_settings_audit`
- Politiques RLS : `tenant_isolation`

</details>

### sites

*Table 🔒* — Implantations géographiques d'une institution (siège, représentations provinciales, laboratoires...).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `province_id` | uuid | FK → `provinces` |  |  | Province d'implantation. |
| `code` | varchar(30) |  | oui |  | Code court unique (dans l'institution). |
| `name` | i18n_text |  | oui |  | Libellé bilingue {fr, en}. |
| `site_type` | varchar(30) |  | oui | 'office' | Nature du site. |
| `address` | text |  |  |  |  |
| `city` | varchar(100) |  |  |  |  |
| `timezone` | varchar(50) |  |  |  | Fuseau propre au site si différent de celui de l'institution. |
| `latitude` | numeric(9,6) |  |  |  |  |
| `longitude` | numeric(9,6) |  |  |  |  |
| `is_active` | boolean |  | oui | true |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |
| `deleted_at` | timestamptz |  |  |  | Suppression logique (archivage) ; NULL = actif. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (site_type IN ('head_office', 'provincial_office', 'office', 'laboratory', 'hospital', 'emergency_center', 'warehouse', 'other'))`
- Unicité : `UNIQUE (organization_id, code)`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### org_unit_types

*Table 🔒* — Niveaux de structure paramétrables par institution : direction générale, direction, division, département, service, bureau, cellule...

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `code` | varchar(30) |  | oui |  | Code court unique (dans l'institution). |
| `name` | i18n_text |  | oui |  | Libellé bilingue {fr, en}. |
| `hierarchy_level` | smallint |  | oui |  | Rang indicatif dans l'organigramme (1 = plus haut). |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((hierarchy_level >= 1) AND (hierarchy_level <= 10)))`
- Unicité : `UNIQUE (organization_id, code)`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### departments

*Table 🔒* — Unités organisationnelles (directions, divisions, services, bureaux) formant l'organigramme arborescent de l'institution.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `parent_id` | uuid | FK → `departments` |  |  | Unité parente (NULL = racine, ex. Direction générale). |
| `org_unit_type_id` | uuid | FK → `org_unit_types` | oui |  | Niveau de l'unité (direction, service...). |
| `site_id` | uuid | FK → `sites` |  |  | Site principal de l'unité. |
| `code` | varchar(30) |  | oui |  | Code court unique (dans l'institution). |
| `name` | i18n_text |  | oui |  | Libellé bilingue {fr, en}. |
| `short_name` | varchar(50) |  |  |  |  |
| `valid_from` | date |  | oui | CURRENT_DATE | Date de création de l'unité (historisation de l'organigramme). |
| `valid_to` | date |  |  |  | Date de suppression/fusion de l'unité. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |
| `deleted_at` | timestamptz |  |  |  | Suppression logique (archivage) ; NULL = actif. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((parent_id IS DISTINCT FROM id))`
- Contrôle : `CHECK (((valid_to IS NULL) OR (valid_to >= valid_from)))`
- Unicité : `UNIQUE (organization_id, code)`
- Unicité : `UNIQUE (organization_id, id)`
- Index : `CREATE INDEX departments_parent_idx ON departments (organization_id, parent_id)`
- Déclencheurs : `departments_no_cycle`
- Politiques RLS : `tenant_isolation`

</details>

### job_categories

*Table 🔒* — Catégories professionnelles (paramétrées selon le statut applicable à l'institution ; non pré-remplies).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `code` | varchar(30) |  | oui |  | Code court unique (dans l'institution). |
| `name` | i18n_text |  | oui |  | Libellé bilingue {fr, en}. |
| `sort_order` | smallint |  | oui | 0 |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Unicité : `UNIQUE (organization_id, code)`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### job_grades

*Table 🔒* — Grades administratifs. Les intitulés officiels sont à fournir par chaque institution.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `job_category_id` | uuid | FK → `job_categories` |  |  | Catégorie professionnelle du grade. |
| `code` | varchar(30) |  | oui |  | Code court unique (dans l'institution). |
| `name` | i18n_text |  | oui |  | Libellé bilingue {fr, en}. |
| `rank_order` | smallint |  | oui | 0 | Ordre hiérarchique (pour promotions et tris). |
| `is_active` | boolean |  | oui | true |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Unicité : `UNIQUE (organization_id, code)`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### positions

*Table 🔒* — Postes et fonctions budgétaires rattachés à une unité. Base de la planification des effectifs et des postes vacants.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `department_id` | uuid | FK → `departments` | oui |  |  |
| `job_grade_id` | uuid | FK → `job_grades` |  |  | Grade requis ou de référence pour le poste. |
| `code` | varchar(30) |  | oui |  | Code court unique (dans l'institution). |
| `title` | i18n_text |  | oui |  | Intitulé bilingue {fr, en}. |
| `description` | i18n_text |  |  |  |  |
| `is_unit_head` | boolean |  | oui | false | Le titulaire est responsable de l'unité (chef de service, directeur...). |
| `budgeted_headcount` | smallint |  | oui | 1 | Nombre de titulaires prévus (postes budgétisés). |
| `status` | varchar(20) |  | oui | 'active' | planned = à créer, frozen = gelé, closed = supprimé. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |
| `deleted_at` | timestamptz |  |  |  | Suppression logique (archivage) ; NULL = actif. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((budgeted_headcount >= 0))`
- Contrôle : `CHECK (status IN ('planned', 'active', 'frozen', 'closed'))`
- Unicité : `UNIQUE (organization_id, code)`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### contract_types

*Table 🔒* — Types d'engagement ou statuts (ex. statutaire, contractuel, consultant, stagiaire), paramétrés par institution.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `code` | varchar(30) |  | oui |  | Code court unique (dans l'institution). |
| `name` | i18n_text |  | oui |  | Libellé bilingue {fr, en}. |
| `has_end_date` | boolean |  | oui | false | Le contrat doit avoir une date de fin. |
| `is_statutory` | boolean |  | oui | false | Agent sous statut de la fonction publique (acte de nomination plutôt que contrat). |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Unicité : `UNIQUE (organization_id, code)`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### reference_values

*Table 🔒* — Listes de valeurs bilingues paramétrables (situation administrative, motifs d'absence, domaines de formation, types de sanction...). organization_id NULL = valeur nationale commune.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` |  |  | NULL = valeur partagée par toutes les institutions. |
| `domain` | varchar(50) |  | oui |  | Liste concernée, ex. administrative_situation, absence_reason, training_domain, sanction_type, award_type, marital_status, id_document_type. |
| `code` | varchar(50) |  | oui |  | Code stable de la valeur. |
| `label` | i18n_text |  | oui |  | Libellé traduit. |
| `sort_order` | smallint |  | oui | 0 |  |
| `is_active` | boolean |  | oui | true |  |
| `metadata` | jsonb |  | oui | '{}' | Attributs complémentaires propres à la liste. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Unicité : `UNIQUE (organization_id, id)`
- Index : `CREATE UNIQUE INDEX reference_values_uq ON reference_values (COALESCE(organization_id, '00000000-0000-0000-0000-000000000000'::uuid), domain, code)`
- Politiques RLS : `tenant_read`, `tenant_write`

</details>

### public_holidays

*Table 🔒* — Jours fériés (calendrier à saisir par l'administration ; utilisés pour le calcul des congés et présences).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` |  |  | NULL = jour férié national. |
| `province_id` | uuid | FK → `provinces` |  |  | Jour férié propre à une province, facultatif. |
| `holiday_date` | date |  | oui |  |  |
| `name` | i18n_text |  | oui |  | Libellé bilingue {fr, en}. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Unicité : `UNIQUE (organization_id, id)`
- Index : `CREATE UNIQUE INDEX public_holidays_uq ON public_holidays (COALESCE(organization_id, '00000000-0000-0000-0000-000000000000'::uuid), COALESCE(province_id, '00000000-0000-0000-0000-000000000000'::uuid), holiday_date)`
- Politiques RLS : `tenant_read`, `tenant_write`

</details>

### currency_rates

*Table 🔒* — Taux de change retenus par l'institution (ex. USD -> CDF) pour la paie et les frais de mission.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `base_currency` | currency_code | FK → `currencies` | oui |  |  |
| `quote_currency` | currency_code | FK → `currencies` | oui |  |  |
| `rate` | numeric(18,6) |  | oui |  | 1 unité de base_currency = rate unités de quote_currency. |
| `rate_date` | date |  | oui |  | Date d'effet du taux. |
| `source` | varchar(100) |  |  |  | Origine du taux (BCC, décision interne...). |
| `created_by` | uuid |  |  |  | Utilisateur auteur de la création. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((base_currency) <> (quote_currency)))`
- Contrôle : `CHECK ((rate > (0)))`
- Unicité : `UNIQUE (organization_id, base_currency, quote_currency, rate_date)`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

## Sécurité, habilitations et workflows de validation (M01, M18)

### users

*Table 🔒* — Comptes de connexion. Un compte peut être rattaché à plusieurs institutions (user_organizations) et, pour le portail agent, à un dossier agent.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `email` | citext |  | oui |  | Identifiant de connexion (insensible à la casse). |
| `username` | varchar(60) |  |  |  |  |
| `display_name` | varchar(150) |  | oui |  |  |
| `password_hash` | varchar(255) |  |  |  | Empreinte bcrypt/argon2 (jamais le mot de passe). NULL si SSO. |
| `locale` | locale_code | FK → `languages` | oui | 'fr' | Langue d'interface préférée (fr/en). Utilisée aussi pour les notifications et documents personnels. |
| `timezone` | varchar(50) |  |  |  |  |
| `mfa_enabled` | boolean |  | oui | false | Authentification multifacteur active (obligatoire pour les profils sensibles). |
| `mfa_secret_encrypted` | text |  |  |  | Secret TOTP chiffré par l'application. |
| `mfa_recovery_codes_encrypted` | text |  |  |  |  |
| `is_platform_admin` | boolean |  | oui | false | Administrateur national de la plateforme (accès multi-institutions tracé). |
| `status` | varchar(20) |  | oui | 'active' | invited, active, locked (trop d'échecs), disabled. |
| `failed_login_count` | smallint |  | oui | 0 | Compteur d'échecs pour le verrouillage automatique. |
| `password_changed_at` | timestamptz |  |  |  |  |
| `last_login_at` | timestamptz |  |  |  |  |
| `email_verified_at` | timestamptz |  |  |  |  |
| `remember_token` | varchar(100) |  |  |  |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |
| `deleted_at` | timestamptz |  |  |  | Suppression logique (archivage) ; NULL = actif. |
| `mfa_confirmed_at` | timestamptz |  |  |  | Date d'activation de la vérification en deux étapes (code TOTP confirmé). |
| `mfa_last_used_step` | bigint |  |  |  | Dernier pas de temps TOTP accepté : un même code ne peut pas servir deux fois. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((NOT mfa_enabled) OR (mfa_secret_encrypted IS NOT NULL)))`
- Contrôle : `CHECK (status IN ('invited', 'active', 'locked', 'disabled'))`
- Unicité : `UNIQUE (email)`
- Unicité : `UNIQUE (username)`
- Déclencheurs : `users_audit`
- Politiques RLS : `users_insert`, `users_read`, `users_update`

</details>

### permissions

*Table 🔒* — Catalogue des permissions élémentaires (défini par le code applicatif, libellés bilingues).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `code` | varchar(100) |  | oui |  | Code de permission, ex. employees.view, payroll.approve, discipline.view. |
| `module` | varchar(10) |  | oui |  | Module fonctionnel (M01...M18). |
| `name` | i18n_text |  | oui |  | Libellé bilingue {fr, en}. |
| `is_sensitive` | boolean |  | oui | false | Permission sur données sensibles (paie, discipline, données personnelles) : MFA exigée et consultation journalisée. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Unicité : `UNIQUE (code)`
- Politiques RLS : `global_read`, `global_write`

</details>

### roles

*Table 🔒* — Rôles configurables (Administrateur national, Directeur RH, Responsable paie, Chef de service, Agent, Auditeur...). organization_id NULL = modèle national réutilisable.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` |  |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `code` | varchar(60) |  | oui |  | Code court unique (dans l'institution). |
| `name` | i18n_text |  | oui |  | Libellé bilingue {fr, en}. |
| `scope_level` | varchar(20) |  | oui | 'organization' | national = rôle transverse ; organization = rôle propre à une institution. |
| `is_system` | boolean |  | oui | false | Rôle fourni par la plateforme, non supprimable. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((((scope_level) = 'organization') OR (organization_id IS NULL)))`
- Contrôle : `CHECK (scope_level IN ('national', 'organization'))`
- Unicité : `UNIQUE (organization_id, id)`
- Index : `CREATE UNIQUE INDEX roles_uq ON roles (COALESCE(organization_id, '00000000-0000-0000-0000-000000000000'::uuid), code)`
- Politiques RLS : `tenant_read`, `tenant_write`

</details>

### role_permissions

*Table 🔒* — Association N-N rôles / permissions.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `role_id` | uuid | PK FK → `roles` | oui |  |  |
| `permission_id` | uuid | PK FK → `permissions` | oui |  |  |

<details><summary>Contraintes, index et déclencheurs</summary>

- Déclencheurs : `role_permissions_audit`
- Politiques RLS : `role_permissions_read`, `role_permissions_write`

</details>

### user_organizations

*Table 🔒* — Rattachement d'un compte à une institution. Détermine la liste app.organization_ids injectée dans la session PostgreSQL.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `user_id` | uuid | FK → `users` | oui |  |  |
| `employee_id` | uuid | FK → `employees` |  |  | Dossier agent lié au compte dans cette institution (portail personnel). |
| `is_default` | boolean |  | oui | false | Institution active à la connexion. |
| `status` | varchar(20) |  | oui | 'active' | Statut (valeurs contrôlées, traduites par l'interface). |
| `valid_from` | date |  | oui | CURRENT_DATE | Début de validité. |
| `valid_to` | date |  |  |  | Fin de validité (NULL = en vigueur). |
| `granted_by` | uuid | FK → `users` |  |  | Auteur de l'habilitation (traçabilité). |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (status IN ('active', 'suspended', 'revoked'))`
- Unicité : `UNIQUE (organization_id, id)`
- Unicité : `UNIQUE (organization_id, user_id)`
- Index : `CREATE UNIQUE INDEX user_organizations_one_default ON user_organizations (user_id) WHERE is_default`
- Index : `CREATE UNIQUE INDEX user_organizations_employee_uq ON user_organizations (employee_id) WHERE (employee_id IS NOT NULL)`
- Déclencheurs : `user_organizations_audit`
- Politiques RLS : `tenant_isolation`, `user_organizations_login`

</details>

### user_role_assignments

*Table 🔒* — Attribution d'un rôle à un utilisateur, avec un périmètre : toute l'institution, un site, une unité (et ses sous-unités) ou son propre dossier.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `user_id` | uuid | FK → `user_organizations` | oui |  |  |
| `role_id` | uuid | FK → `roles` | oui |  |  |
| `scope_type` | varchar(20) |  | oui | 'organization' | Périmètre du rôle. |
| `scope_id` | uuid |  |  |  | Identifiant du site ou de l'unité si scope_type = site / department. |
| `valid_from` | date |  | oui | CURRENT_DATE | Début de l'habilitation (délégations temporaires possibles). |
| `valid_to` | date |  |  |  | Fin de l'habilitation. |
| `granted_by` | uuid | FK → `users` |  |  |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (scope_type IN ('organization', 'self')) = (scope_id IS NULL)))`
- Contrôle : `CHECK (scope_type IN ('organization', 'site', 'department', 'self'))`
- Unicité : `UNIQUE (organization_id, id)`
- Déclencheurs : `user_role_assignments_audit`
- Politiques RLS : `tenant_isolation`

</details>

### login_history

*Table 🔒* — Historique des connexions et tentatives (ajout seul).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | bigint | PK | oui |  | Identifiant technique (UUID). |
| `user_id` | uuid | FK → `users` |  |  |  |
| `email_attempted` | citext |  |  |  |  |
| `organization_id` | uuid | FK → `organizations` |  |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `occurred_at` | timestamptz |  | oui | now() |  |
| `success` | boolean |  | oui |  |  |
| `failure_reason` | varchar(50) |  |  |  |  |
| `ip_address` | inet |  |  |  |  |
| `user_agent` | text |  |  |  |  |
| `mfa_used` | boolean |  | oui | false |  |

<details><summary>Contraintes, index et déclencheurs</summary>

- Index : `CREATE INDEX login_history_user_idx ON login_history (user_id, occurred_at DESC)`
- Déclencheurs : `login_history_append_only`
- Politiques RLS : `login_insert`, `login_read`

</details>

### workflow_definitions

*Table 🔒* — Circuits de validation paramétrables par institution (congés, missions, mutations, corrections de présence, recrutement...).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `code` | varchar(60) |  | oui |  | Code court unique (dans l'institution). |
| `subject_type` | varchar(60) |  | oui |  | Type d'objet validé : leave_request, mission, career_event, attendance_adjustment, payroll_adjustment, application... |
| `name` | i18n_text |  | oui |  | Libellé bilingue {fr, en}. |
| `version` | integer |  | oui | 1 | Version du circuit ; les demandes en cours gardent la version de leur création. |
| `is_active` | boolean |  | oui | true |  |
| `conditions` | jsonb |  | oui | '{}' | Critères d'application (ex. type de congé, durée > N jours). |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Unicité : `UNIQUE (organization_id, code, version)`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### workflow_steps

*Table 🔒* — Étapes ordonnées d'un circuit. Ex. congé : avis du chef de service -> contrôle RH -> décision de l'autorité.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `workflow_definition_id` | uuid | FK → `workflow_definitions` | oui |  |  |
| `step_order` | smallint |  | oui |  |  |
| `name` | i18n_text |  | oui |  | Libellé bilingue {fr, en}. |
| `approver_type` | varchar(30) |  | oui |  | supervisor = supérieur hiérarchique, unit_head = responsable de l'unité, role = tout titulaire du rôle, user = personne désignée. |
| `approver_role_id` | uuid | FK → `roles` |  |  |  |
| `approver_user_id` | uuid | FK → `users` |  |  |  |
| `action_kind` | varchar(20) |  | oui | 'decision' | opinion = avis, control = contrôle, decision = décision finale. |
| `sla_hours` | integer |  |  |  | Délai cible de traitement (relances). |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (action_kind IN ('opinion', 'control', 'decision'))`
- Contrôle : `CHECK (approver_type IN ('supervisor', 'unit_head', 'role', 'user'))`
- Contrôle : `CHECK ((((approver_type) <> 'role') OR (approver_role_id IS NOT NULL)))`
- Contrôle : `CHECK ((((approver_type) <> 'user') OR (approver_user_id IS NOT NULL)))`
- Contrôle : `CHECK ((sla_hours > 0))`
- Contrôle : `CHECK ((step_order > 0))`
- Unicité : `UNIQUE (organization_id, id)`
- Unicité : `UNIQUE (workflow_definition_id, step_order)`
- Politiques RLS : `tenant_isolation`

</details>

### workflow_instances

*Table 🔒* — Exécution d'un circuit pour un objet donné (relation polymorphe subject_type/subject_id, au sens Laravel morphTo).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `workflow_definition_id` | uuid | FK → `workflow_definitions` | oui |  |  |
| `subject_type` | varchar(60) |  | oui |  | Type de l'objet (identique à workflow_definitions.subject_type). |
| `subject_id` | uuid |  | oui |  | Identifiant de l'objet validé. |
| `status` | varchar(20) |  | oui | 'in_progress' | Statut (valeurs contrôlées, traduites par l'interface). |
| `current_step_order` | smallint |  |  |  | Étape en attente. |
| `started_by` | uuid | FK → `users` |  |  |  |
| `started_at` | timestamptz |  | oui | now() |  |
| `completed_at` | timestamptz |  |  |  |  |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (status IN ('in_progress', 'approved', 'rejected', 'cancelled'))`
- Unicité : `UNIQUE (organization_id, id)`
- Index : `CREATE UNIQUE INDEX workflow_instances_active_uq ON workflow_instances (subject_type, subject_id) WHERE ((status)::text = 'in_progress'::text)`
- Politiques RLS : `tenant_isolation`

</details>

### workflow_actions

*Table 🔒* — Journal des avis et décisions de chaque étape (ajout seul).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `workflow_instance_id` | uuid | FK → `workflow_instances` | oui |  |  |
| `step_order` | smallint |  | oui |  |  |
| `actor_user_id` | uuid | FK → `users` | oui |  |  |
| `on_behalf_of_user_id` | uuid | FK → `users` |  |  | Titulaire initial en cas de délégation. |
| `action` | varchar(20) |  | oui |  | approve, reject, return (renvoi pour complément), comment, delegate, cancel. |
| `comment` | text |  |  |  |  |
| `acted_at` | timestamptz |  | oui | now() |  |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (action IN ('approve', 'reject', 'return', 'comment', 'delegate', 'cancel'))`
- Unicité : `UNIQUE (organization_id, id)`
- Déclencheurs : `workflow_actions_append_only`
- Politiques RLS : `tenant_isolation`

</details>

## Personnel, documents, contrats et carrières (M03, M05, M06, M16)

### people

*Table 🔒* — Identité de la personne physique, indépendante de toute institution. Une même personne peut avoir un dossier INSP et un dossier COUSP.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `last_name` | varchar(100) |  | oui |  | Nom. |
| `middle_name` | varchar(100) |  |  |  | Postnom. |
| `first_name` | varchar(100) |  |  |  | Prénom. |
| `sex` | char(1) |  | oui |  | M ou F (état civil). |
| `birth_date` | date |  |  |  |  |
| `birth_place` | varchar(150) |  |  |  |  |
| `nationality_code` | char(2) |  |  |  | Code pays ISO 3166-1 alpha-2. |
| `id_document_type_code` | varchar(50) |  |  |  | Type de pièce officielle (reference_values, domaine id_document_type). |
| `id_document_number` | varchar(60) |  |  |  | Numéro de la pièce ; unique par type pour détecter les doublons inter-institutions. |
| `marital_status_code` | varchar(50) |  |  |  | Situation matrimoniale (reference_values, domaine marital_status). |
| `created_by_organization_id` | uuid | FK → `organizations` | oui |  | Institution qui a créé la fiche (visibilité initiale). |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |
| `deleted_at` | timestamptz |  |  |  | Suppression logique (archivage) ; NULL = actif. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (sex IN ('M', 'F'))`
- Index : `CREATE UNIQUE INDEX people_identity_document_uq ON people (id_document_type_code, id_document_number) WHERE ((id_document_number IS NOT NULL) AND (deleted_at IS NULL))`
- Index : `CREATE INDEX people_name_idx ON people (lower((last_name)::text), lower((first_name)::text), birth_date)`
- Déclencheurs : `people_audit`
- Politiques RLS : `people_insert`, `people_read`, `people_update`

</details>

### employees

*Table 🔒* — Dossier administratif d'un agent dans une institution : référence centrale de l'application (RG002, RG003).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `person_id` | uuid | FK → `people` | oui |  | Personne physique concernée. |
| `employee_number` | varchar(50) |  | oui |  | Matricule interne, unique dans l'institution (RG003). |
| `administrative_number` | varchar(50) |  |  |  | Matricule administratif officiel (fonction publique), s'il existe. |
| `service_card_number` | varchar(50) |  |  |  | Numéro de carte de service. |
| `hire_date` | date |  | oui |  | Date d'engagement dans l'institution. |
| `seniority_date` | date |  |  |  | Date de prise en compte de l'ancienneté si différente. |
| `lifecycle_status` | varchar(20) |  | oui | 'pre_hire' | Cycle de vie : pre_hire (recruté non installé), active, suspended, exited. Congé et mission sont déduits des tables dédiées. |
| `administrative_situation_id` | uuid | FK → `reference_values` |  |  | Situation administrative officielle (activité, détachement, disponibilité...) - reference_values. |
| `preferred_locale` | locale_code | FK → `languages` |  |  | Langue des documents générés pour l'agent (bulletins, décisions). NULL = langue du compte ou de l'institution. |
| `photo_document_id` | uuid | FK → `documents` |  |  |  |
| `exited_at` | date |  |  |  | Date effective de sortie. |
| `created_by` | uuid | FK → `users` |  |  | Utilisateur auteur de la création. |
| `updated_by` | uuid | FK → `users` |  |  | Utilisateur auteur de la dernière modification. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |
| `deleted_at` | timestamptz |  |  |  | Suppression logique (archivage) ; NULL = actif. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((((lifecycle_status) = 'exited') = (exited_at IS NOT NULL)))`
- Contrôle : `CHECK (lifecycle_status IN ('pre_hire', 'active', 'suspended', 'exited'))`
- Unicité : `UNIQUE (organization_id, employee_number)`
- Unicité : `UNIQUE (organization_id, id)`
- Unicité : `UNIQUE (organization_id, person_id)`
- Index : `CREATE UNIQUE INDEX employees_admin_number_uq ON employees (organization_id, administrative_number) WHERE (administrative_number IS NOT NULL)`
- Déclencheurs : `employees_audit`
- Politiques RLS : `tenant_isolation`

</details>

### employee_status_history

*Table 🔒* — Historique des statuts et situations administratives (aucun chevauchement de périodes).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `lifecycle_status` | varchar(20) |  | oui |  |  |
| `administrative_situation_id` | uuid | FK → `reference_values` |  |  |  |
| `start_date` | date |  | oui |  | Date de début. |
| `end_date` | date |  |  |  | Date de fin (NULL = en cours). |
| `reason` | text |  |  |  |  |
| `decision_reference` | varchar(100) |  |  |  | Référence de l'acte ayant motivé le changement. |
| `created_by` | uuid | FK → `users` |  |  | Utilisateur auteur de la création. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((end_date IS NULL) OR (end_date >= start_date)))`
- Unicité : `UNIQUE (organization_id, id)`
- Exclusion (pas de chevauchement) : `EXCLUDE USING gist (employee_id WITH =, daterange(start_date, end_date, '[]') WITH &&)`
- Déclencheurs : `employee_status_history_audit`
- Politiques RLS : `tenant_isolation`

</details>

### employee_contacts

*Table 🔒* — Coordonnées de l'agent et personnes à contacter en cas d'urgence.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `contact_type` | varchar(20) |  | oui |  |  |
| `label` | varchar(60) |  |  |  |  |
| `value` | text |  | oui |  | Numéro, email ou adresse. |
| `contact_name` | varchar(150) |  |  |  | Nom de la personne à contacter (urgence). |
| `relationship` | varchar(60) |  |  |  | Lien avec l'agent (conjoint, parent...). |
| `is_primary` | boolean |  | oui | false |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((((contact_type) <> 'emergency_contact') OR (contact_name IS NOT NULL)))`
- Contrôle : `CHECK (contact_type IN ('phone', 'email', 'address', 'emergency_contact'))`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### document_types

*Table 🔒* — Types de pièces (CV, pièce d'identité, diplôme, contrat, acte de nomination, décision d'affectation, photo, bulletin...).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` |  |  | NULL = type national commun. |
| `code` | varchar(50) |  | oui |  | Code court unique (dans l'institution). |
| `name` | i18n_text |  | oui |  | Libellé bilingue {fr, en}. |
| `category` | varchar(30) |  | oui |  |  |
| `is_required_for_employee` | boolean |  | oui | false | Pièce obligatoire du dossier (alertes sur documents manquants). |
| `has_expiry` | boolean |  | oui | false | La pièce a une date d'expiration (alertes de renouvellement). |
| `confidentiality` | varchar(20) |  | oui | 'internal' | Niveau d'accès par défaut. |
| `retention_years` | smallint |  |  |  | Durée de conservation (politique à valider, voir décisions ouvertes). |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (category IN ('identity', 'education', 'contract', 'decision', 'payroll', 'mission', 'attendance', 'discipline', 'training', 'recruitment', 'other'))`
- Contrôle : `CHECK (confidentiality IN ('public', 'internal', 'confidential', 'restricted'))`
- Contrôle : `CHECK ((retention_years > 0))`
- Unicité : `UNIQUE (organization_id, id)`
- Index : `CREATE UNIQUE INDEX document_types_uq ON document_types (COALESCE(organization_id, '00000000-0000-0000-0000-000000000000'::uuid), code)`
- Politiques RLS : `tenant_read`, `tenant_write`

</details>

### documents

*Table 🔒* — Métadonnées des fichiers stockés dans MinIO/S3 (le fichier n'est jamais en base). Versionnés et archivables. Correspond à employee_documents du cahier des charges, étendu aux autres objets.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `document_type_id` | uuid | FK → `document_types` | oui |  |  |
| `employee_id` | uuid | FK → `employees` |  |  | Agent concerné (classement par agent). |
| `owner_type` | varchar(60) |  |  |  | Objet métier rattaché (mission, contract, payslip, disciplinary_case...) - relation polymorphe. |
| `owner_id` | uuid |  |  |  | Identifiant de l'objet rattaché. |
| `title` | varchar(255) |  | oui |  | Intitulé bilingue {fr, en}. |
| `language` | locale_code | FK → `languages` |  |  | Langue du document (fr/en) pour les documents générés. |
| `storage_disk` | varchar(30) |  | oui | 's3' |  |
| `storage_key` | text |  | oui |  | Chemin de l'objet dans le compartiment privé. |
| `original_filename` | varchar(255) |  |  |  |  |
| `mime_type` | varchar(100) |  | oui |  |  |
| `size_bytes` | bigint |  | oui |  |  |
| `checksum_sha256` | char(64) |  | oui |  | Empreinte d'intégrité du fichier. |
| `version` | integer |  | oui | 1 | Numéro de version ; la version précédente passe au statut superseded. |
| `previous_version_id` | uuid | FK → `documents` |  |  | Version remplacée. |
| `issued_on` | date |  |  |  |  |
| `expires_on` | date |  |  |  | Date d'expiration (pièce d'identité, certificat...). |
| `confidentiality` | varchar(20) |  | oui | 'internal' |  |
| `is_visible_to_employee` | boolean |  | oui | false | Téléchargeable depuis le portail agent. |
| `status` | varchar(20) |  | oui | 'active' | Statut (valeurs contrôlées, traduites par l'interface). |
| `archived_at` | timestamptz |  |  |  |  |
| `uploaded_by` | uuid | FK → `users` |  |  |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((expires_on IS NULL) OR (issued_on IS NULL) OR (expires_on >= issued_on)))`
- Contrôle : `CHECK (((owner_type IS NULL) = (owner_id IS NULL)))`
- Contrôle : `CHECK (confidentiality IN ('public', 'internal', 'confidential', 'restricted'))`
- Contrôle : `CHECK ((size_bytes >= 0))`
- Contrôle : `CHECK (status IN ('active', 'superseded', 'archived'))`
- Contrôle : `CHECK ((version > 0))`
- Unicité : `UNIQUE (organization_id, id)`
- Unicité : `UNIQUE (organization_id, storage_key)`
- Index : `CREATE INDEX documents_employee_idx ON documents (organization_id, employee_id, document_type_id)`
- Index : `CREATE INDEX documents_expiry_idx ON documents (organization_id, expires_on) WHERE ((expires_on IS NOT NULL) AND ((status)::text = 'active'::text))`
- Politiques RLS : `tenant_isolation`

</details>

### employment_contracts

*Table 🔒* — Contrats ou actes d'engagement successifs (RG004 : historisés, jamais supprimés après validation). Pas de chevauchement de contrats validés pour un même dossier.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `contract_type_id` | uuid | FK → `contract_types` | oui |  |  |
| `reference_number` | varchar(100) |  | oui |  | Numéro du contrat ou de l'acte. |
| `start_date` | date |  | oui |  | Date de début. |
| `end_date` | date |  |  |  | Date de fin (NULL = en cours). |
| `probation_end_date` | date |  |  |  | Fin de période d'essai, le cas échéant. |
| `position_id` | uuid | FK → `positions` |  |  | Poste d'engagement. |
| `job_grade_id` | uuid | FK → `job_grades` |  |  | Grade à l'engagement. |
| `weekly_hours` | numeric(5,2) |  |  |  |  |
| `previous_contract_id` | uuid | FK → `employment_contracts` |  |  | Contrat renouvelé (chaînage des renouvellements). |
| `signed_document_id` | uuid | FK → `documents` |  |  | Contrat signé numérisé. |
| `status` | varchar(20) |  | oui | 'draft' | draft -> pending_approval -> active -> ended/terminated ; cancelled avant validation uniquement. |
| `termination_reason` | text |  |  |  |  |
| `approved_by` | uuid | FK → `users` |  |  | Utilisateur ayant validé. |
| `approved_at` | timestamptz |  |  |  | Date de validation. |
| `created_by` | uuid | FK → `users` |  |  | Utilisateur auteur de la création. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((end_date IS NULL) OR (end_date >= start_date)))`
- Contrôle : `CHECK ((((status) <> ALL ((ARRAY['active', 'ended', 'terminated']))) OR (approved_at IS NOT NULL)))`
- Contrôle : `CHECK (status IN ('draft', 'pending_approval', 'active', 'suspended', 'ended', 'terminated', 'cancelled'))`
- Contrôle : `CHECK ((weekly_hours > (0)))`
- Unicité : `UNIQUE (organization_id, id)`
- Unicité : `UNIQUE (organization_id, reference_number)`
- Exclusion (pas de chevauchement) : `EXCLUDE USING gist (employee_id WITH =, daterange(start_date, end_date, '[]') WITH &&) WHERE (status IN ('active', 'suspended', 'ended', 'terminated'))`
- Déclencheurs : `employment_contracts_audit`
- Politiques RLS : `tenant_isolation`

</details>

### employee_assignments

*Table 🔒* — Affectations historisées (RG005) : unité, poste, site, supérieur hiérarchique. L'affectation actuelle est celle dont la période couvre la date du jour (vue v_current_assignments) : l'historique n'est jamais écrasé.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `department_id` | uuid | FK → `departments` | oui |  |  |
| `position_id` | uuid | FK → `positions` |  |  | Poste occupé. |
| `site_id` | uuid | FK → `sites` |  |  |  |
| `supervisor_employee_id` | uuid | FK → `employees` |  |  | Supérieur hiérarchique direct (pour les circuits de validation). |
| `function_title` | i18n_text |  |  |  | Intitulé de fonction exercée si différent du poste. |
| `is_primary` | boolean |  | oui | true | Affectation principale (une seule à la fois) ; les secondaires couvrent intérims et cellules. |
| `is_interim` | boolean |  | oui | false | Fonction exercée par intérim. |
| `start_date` | date |  | oui |  | Date de début. |
| `end_date` | date |  |  |  | Date de fin (NULL = en cours). |
| `career_event_id` | uuid | FK → `career_events` |  |  | Décision (mutation, nomination...) à l'origine de l'affectation. |
| `status` | varchar(20) |  | oui | 'active' | planned = future, active, ended, cancelled. |
| `created_by` | uuid | FK → `users` |  |  | Utilisateur auteur de la création. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((end_date IS NULL) OR (end_date >= start_date)))`
- Contrôle : `CHECK ((supervisor_employee_id IS DISTINCT FROM employee_id))`
- Contrôle : `CHECK (status IN ('planned', 'active', 'ended', 'cancelled'))`
- Unicité : `UNIQUE (organization_id, id)`
- Exclusion (pas de chevauchement) : `EXCLUDE USING gist (employee_id WITH =, daterange(start_date, end_date, '[]') WITH &&) WHERE ((is_primary AND ((status) <> 'cancelled')))`
- Index : `CREATE INDEX employee_assignments_dept_idx ON employee_assignments (organization_id, department_id) WHERE (end_date IS NULL)`
- Déclencheurs : `employee_assignments_audit`
- Politiques RLS : `tenant_isolation`

</details>

### employee_grades

*Table 🔒* — Historique du grade et de l'échelon de l'agent ; utilisé par le moteur de paie pour retrouver le barème applicable à une date.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `job_grade_id` | uuid | FK → `job_grades` | oui |  |  |
| `step` | smallint |  |  |  | Échelon dans le grade. |
| `start_date` | date |  | oui |  | Date de début. |
| `end_date` | date |  |  |  | Date de fin (NULL = en cours). |
| `career_event_id` | uuid | FK → `career_events` |  |  | Promotion/avancement à l'origine du changement. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((end_date IS NULL) OR (end_date >= start_date)))`
- Contrôle : `CHECK ((step > 0))`
- Unicité : `UNIQUE (organization_id, id)`
- Exclusion (pas de chevauchement) : `EXCLUDE USING gist (employee_id WITH =, daterange(start_date, end_date, '[]') WITH &&)`
- Déclencheurs : `employee_grades_audit`
- Politiques RLS : `tenant_isolation`

</details>

### career_events

*Table 🔒* — Historique de carrière : nominations, promotions, mutations, détachements, suspensions... Chaque acte validé alimente les affectations/grades.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `event_type` | varchar(30) |  | oui |  | Nature de l'acte. |
| `effective_date` | date |  | oui |  | Date de prise d'effet. |
| `decision_reference` | varchar(100) |  |  |  | Numéro de la décision/arrêté. |
| `decision_date` | date |  |  |  |  |
| `decision_authority` | varchar(150) |  |  |  | Autorité signataire. |
| `decision_document_id` | uuid | FK → `documents` |  |  |  |
| `from_values` | jsonb |  | oui | '{}' | Situation avant (instantané JSON : unité, poste, grade...). |
| `to_values` | jsonb |  | oui | '{}' | Situation après (instantané JSON). |
| `to_department_id` | uuid | FK → `departments` |  |  | Nouvelle unité (mutation/affectation). |
| `to_position_id` | uuid | FK → `positions` |  |  |  |
| `to_job_grade_id` | uuid | FK → `job_grades` |  |  | Nouveau grade (promotion). |
| `to_site_id` | uuid | FK → `sites` |  |  |  |
| `comment` | text |  |  |  |  |
| `status` | varchar(20) |  | oui | 'draft' | applied = répercuté dans affectations/grades. |
| `approved_by` | uuid | FK → `users` |  |  | Utilisateur ayant validé. |
| `approved_at` | timestamptz |  |  |  | Date de validation. |
| `created_by` | uuid | FK → `users` |  |  | Utilisateur auteur de la création. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((((status) <> ALL ((ARRAY['approved', 'applied']))) OR ((approved_by IS NOT NULL) AND (approved_at IS NOT NULL))))`
- Contrôle : `CHECK (event_type IN ('hiring', 'nomination', 'promotion', 'step_advancement', 'grade_change', 'function_change', 'assignment', 'transfer', 'secondment', 'suspension', 'reinstatement', 'contract_renewal', 'exit', 'other'))`
- Contrôle : `CHECK (status IN ('draft', 'pending_approval', 'approved', 'rejected', 'applied', 'cancelled'))`
- Unicité : `UNIQUE (organization_id, id)`
- Index : `CREATE INDEX career_events_employee_idx ON career_events (organization_id, employee_id, effective_date)`
- Déclencheurs : `career_events_audit`
- Politiques RLS : `tenant_isolation`

</details>

### teams

*Table 🔒* — Équipes opérationnelles : équipes de rotation, cellules d'urgence sanitaire, équipes d'intervention rapide (COUSP).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `department_id` | uuid | FK → `departments` |  |  |  |
| `code` | varchar(30) |  | oui |  | Code court unique (dans l'institution). |
| `name` | i18n_text |  | oui |  | Libellé bilingue {fr, en}. |
| `team_type` | varchar(30) |  | oui |  |  |
| `is_active` | boolean |  | oui | true |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (team_type IN ('rotation_team', 'emergency_cell', 'rapid_response', 'project', 'other'))`
- Unicité : `UNIQUE (organization_id, code)`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### team_members

*Table 🔒* — Membres des équipes, avec disponibilité pour la mobilisation rapide.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `team_id` | uuid | FK → `teams` | oui |  |  |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `team_role` | varchar(60) |  |  |  |  |
| `start_date` | date |  | oui |  | Date de début. |
| `end_date` | date |  |  |  | Date de fin (NULL = en cours). |
| `availability` | varchar(20) |  | oui | 'available' | available, on_call (d'astreinte), unavailable, deployed (mobilisé). |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (availability IN ('available', 'on_call', 'unavailable', 'deployed'))`
- Contrôle : `CHECK (((end_date IS NULL) OR (end_date >= start_date)))`
- Unicité : `UNIQUE (organization_id, id)`
- Exclusion (pas de chevauchement) : `EXCLUDE USING gist (team_id WITH =, employee_id WITH =, daterange(start_date, end_date, '[]') WITH &&)`
- Politiques RLS : `tenant_isolation`

</details>

## Temps de travail, pointage hybride et synchronisation Cloud-Edge (M07, M18)

### work_schedules

*Table 🔒* — Régimes horaires : journée normale, travail de nuit, gardes 12 h / 24 h, permanences, rotations, mobilisation exceptionnelle. Les durées et tolérances sont fixées par chaque institution.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `code` | varchar(30) |  | oui |  | Code court unique (dans l'institution). |
| `name` | i18n_text |  | oui |  | Libellé bilingue {fr, en}. |
| `schedule_type` | varchar(20) |  | oui |  | standard, night, guard, on_call (permanence), rotation, exceptional (mobilisation). |
| `weekly_pattern` | jsonb |  | oui | '{}' | Modèle hebdomadaire : jours travaillés et poste par jour, ex. {"mon": "JOUR", "sat": null}. |
| `rotation_cycle_days` | smallint |  |  |  | Longueur du cycle pour les rotations. |
| `late_tolerance_minutes` | smallint |  |  |  | Tolérance de retard ; NULL = paramètre de l'institution. |
| `valid_from` | date |  | oui | CURRENT_DATE | Début de validité. |
| `valid_to` | date |  |  |  | Fin de validité (NULL = en vigueur). |
| `is_active` | boolean |  | oui | true |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((late_tolerance_minutes >= 0))`
- Contrôle : `CHECK ((rotation_cycle_days > 0))`
- Contrôle : `CHECK (schedule_type IN ('standard', 'night', 'guard', 'on_call', 'rotation', 'exceptional'))`
- Unicité : `UNIQUE (organization_id, code)`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### work_shifts

*Table 🔒* — Postes (vacations) d'un régime : ex. JOUR 08:00-16:00, NUIT 20:00-08:00, GARDE24.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `work_schedule_id` | uuid | FK → `work_schedules` | oui |  |  |
| `code` | varchar(30) |  | oui |  | Code court unique (dans l'institution). |
| `name` | i18n_text |  | oui |  | Libellé bilingue {fr, en}. |
| `start_time` | time |  | oui |  |  |
| `end_time` | time |  | oui |  |  |
| `crosses_midnight` | boolean |  | oui | false | Le poste se termine le lendemain. |
| `duration_minutes` | integer |  | oui |  | Durée théorique (1440 = garde de 24 h). |
| `break_minutes` | integer |  | oui | 0 |  |
| `is_guard` | boolean |  | oui | false | Poste de garde (règles de rémunération spécifiques possibles). |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((break_minutes >= 0))`
- Contrôle : `CHECK ((crosses_midnight OR (end_time > start_time) OR (duration_minutes = 1440)))`
- Contrôle : `CHECK (((duration_minutes > 0) AND (duration_minutes <= 1440)))`
- Unicité : `UNIQUE (organization_id, id)`
- Unicité : `UNIQUE (work_schedule_id, code)`
- Politiques RLS : `tenant_isolation`

</details>

### employee_schedules

*Table 🔒* — Régime horaire de référence de l'agent sur une période.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `work_schedule_id` | uuid | FK → `work_schedules` | oui |  |  |
| `start_date` | date |  | oui |  | Date de début. |
| `end_date` | date |  |  |  | Date de fin (NULL = en cours). |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((end_date IS NULL) OR (end_date >= start_date)))`
- Unicité : `UNIQUE (organization_id, id)`
- Exclusion (pas de chevauchement) : `EXCLUDE USING gist (employee_id WITH =, daterange(start_date, end_date, '[]') WITH &&)`
- Politiques RLS : `tenant_isolation`

</details>

### shift_assignments

*Table 🔒* — Planning nominatif : gardes, permanences, rotations, mobilisations. Pas de double planification d'un agent sur des créneaux qui se chevauchent.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `work_shift_id` | uuid | FK → `work_shifts` | oui |  |  |
| `site_id` | uuid | FK → `sites` |  |  |  |
| `team_id` | uuid | FK → `teams` |  |  |  |
| `work_date` | date |  | oui |  | Journée de rattachement du poste (date de début). |
| `starts_at` | timestamptz |  | oui |  | Début effectif prévu (horodatage avec fuseau). |
| `ends_at` | timestamptz |  | oui |  |  |
| `assignment_type` | varchar(20) |  | oui | 'planned' | planned, on_call (permanence), mobilization (urgence), replacement. |
| `status` | varchar(20) |  | oui | 'planned' | Statut (valeurs contrôlées, traduites par l'interface). |
| `created_by` | uuid | FK → `users` |  |  | Utilisateur auteur de la création. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (assignment_type IN ('planned', 'on_call', 'mobilization', 'replacement'))`
- Contrôle : `CHECK ((ends_at > starts_at))`
- Contrôle : `CHECK (status IN ('planned', 'confirmed', 'completed', 'cancelled'))`
- Unicité : `UNIQUE (organization_id, id)`
- Exclusion (pas de chevauchement) : `EXCLUDE USING gist (employee_id WITH =, tstzrange(starts_at, ends_at) WITH &&) WHERE (((status) <> 'cancelled'))`
- Politiques RLS : `tenant_isolation`

</details>

### edge_nodes

*Table 🔒* — Serveurs locaux (Edge) installés dans les sites : collecte des pointages hors connexion et synchronisation avec le Cloud. Ne sont jamais source de vérité pour la paie.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `site_id` | uuid | FK → `sites` | oui |  |  |
| `code` | varchar(30) |  | oui |  | Code court unique (dans l'institution). |
| `name` | varchar(150) |  | oui |  | Libellé bilingue {fr, en}. |
| `auth_key_fingerprint` | varchar(128) |  | oui |  | Empreinte du certificat/clé d'authentification propre au serveur (identité unique). |
| `status` | varchar(20) |  | oui | 'active' | Statut (valeurs contrôlées, traduites par l'interface). |
| `software_version` | varchar(30) |  |  |  |  |
| `last_seen_at` | timestamptz |  |  |  | Dernier contact (heartbeat). |
| `last_synced_until` | timestamptz |  |  |  | Horodatage jusqu'auquel tous les événements locaux ont été transmis et acquittés (point de cohérence). |
| `expected_sync` | boolean |  | oui | true | Le serveur doit être synchronisé avant clôture de paie (RG016). |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (status IN ('provisioning', 'active', 'disabled', 'retired'))`
- Unicité : `UNIQUE (auth_key_fingerprint)`
- Unicité : `UNIQUE (organization_id, code)`
- Unicité : `UNIQUE (organization_id, id)`
- Déclencheurs : `edge_nodes_audit`
- Politiques RLS : `edge_nodes_bootstrap`, `tenant_isolation`

</details>

### attendance_devices

*Table 🔒* — Terminaux de pointage (biométrie, badge RFID, NFC...). Compatibilité à vérifier modèle par modèle.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `site_id` | uuid | FK → `sites` | oui |  |  |
| `edge_node_id` | uuid | FK → `edge_nodes` |  |  | Serveur Edge qui collecte ce terminal (NULL = terminal connecté directement au Cloud). |
| `code` | varchar(30) |  | oui |  | Code court unique (dans l'institution). |
| `vendor` | varchar(60) |  |  |  |  |
| `model` | varchar(60) |  |  |  |  |
| `serial_number` | varchar(100) |  |  |  |  |
| `capture_method` | varchar(20) |  | oui |  |  |
| `protocol` | varchar(30) |  |  |  | Mode d'intégration (SDK, API HTTP, export fichier...). |
| `timezone` | varchar(50) |  |  |  | Fuseau de l'horloge du terminal (conversion des horodatages). |
| `status` | varchar(20) |  | oui | 'active' | Statut (valeurs contrôlées, traduites par l'interface). |
| `last_event_at` | timestamptz |  |  |  |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (capture_method IN ('fingerprint', 'face', 'rfid', 'nfc', 'pin', 'multi'))`
- Contrôle : `CHECK (status IN ('active', 'maintenance', 'disabled', 'retired'))`
- Unicité : `UNIQUE (organization_id, code)`
- Unicité : `UNIQUE (organization_id, id)`
- Unicité : `UNIQUE (vendor, serial_number)`
- Politiques RLS : `tenant_isolation`

</details>

### employee_device_enrollments

*Table 🔒* — Correspondance entre l'identifiant utilisateur du terminal et le dossier agent. AUCUNE donnée biométrique n'est stockée ici.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `attendance_device_id` | uuid | FK → `attendance_devices` |  |  | Terminal concerné ; NULL = identifiant valable sur tous les terminaux de l'institution. |
| `external_user_ref` | varchar(60) |  | oui |  | Identifiant de l'agent dans le terminal (numéro d'enrôlement, badge). |
| `enrolled_at` | timestamptz |  | oui | now() |  |
| `revoked_at` | timestamptz |  |  |  |  |

<details><summary>Contraintes, index et déclencheurs</summary>

- Unicité : `UNIQUE (organization_id, id)`
- Index : `CREATE UNIQUE INDEX enrollments_device_ref_uq ON employee_device_enrollments (organization_id, attendance_device_id, external_user_ref) WHERE ((revoked_at IS NULL) AND (attendance_device_id IS NOT NULL))`
- Index : `CREATE UNIQUE INDEX enrollments_org_ref_uq ON employee_device_enrollments (organization_id, external_user_ref) WHERE ((revoked_at IS NULL) AND (attendance_device_id IS NULL))`
- Politiques RLS : `tenant_isolation`

</details>

### sync_batches

*Table 🔒* — Lots de synchronisation envoyés par les serveurs Edge (correspond à sync_events du cahier des charges). L'identifiant est généré par l'Edge : un lot renvoyé est reconnu. Chaque envoi et accusé de réception est tracé.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui |  | Identifiant du lot généré par le serveur Edge (idempotence). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `edge_node_id` | uuid | FK → `edge_nodes` | oui |  |  |
| `direction` | varchar(10) |  | oui | 'upload' |  |
| `payload_type` | varchar(30) |  | oui | 'attendance_events' |  |
| `first_sequence` | bigint |  |  |  | Premier numéro de séquence local contenu. |
| `last_sequence` | bigint |  |  |  | Dernier numéro de séquence local contenu. |
| `covers_until` | timestamptz |  |  |  | L'Edge garantit avoir transmis tous ses événements antérieurs à cet instant. |
| `item_count` | integer |  | oui | 0 |  |
| `accepted_count` | integer |  | oui | 0 |  |
| `duplicate_count` | integer |  | oui | 0 | Événements déjà reçus (ignorés sans erreur). |
| `rejected_count` | integer |  | oui | 0 |  |
| `status` | varchar(20) |  | oui | 'received' | Statut (valeurs contrôlées, traduites par l'interface). |
| `error_details` | jsonb |  |  |  |  |
| `payload_checksum` | char(64) |  |  |  |  |
| `received_at` | timestamptz |  | oui | now() |  |
| `acknowledged_at` | timestamptz |  |  |  | Accusé de réception renvoyé à l'Edge. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((last_sequence IS NULL) OR (first_sequence IS NULL) OR (last_sequence >= first_sequence)))`
- Contrôle : `CHECK (direction IN ('upload', 'download'))`
- Contrôle : `CHECK ((item_count >= 0))`
- Contrôle : `CHECK (status IN ('received', 'processing', 'acknowledged', 'partially_rejected', 'failed'))`
- Unicité : `UNIQUE (organization_id, id)`
- Index : `CREATE INDEX sync_batches_node_idx ON sync_batches (edge_node_id, received_at DESC)`
- Politiques RLS : `tenant_isolation`

</details>

### attendance_events

*Table 🔒* — Événements de pointage BRUTS, conservés intégralement (RG006). Trois sources : terminaux (via Edge ou direct), saisie manuelle autorisée, import de fichiers.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui |  | Identifiant généré à la source (Edge, terminal ou application) : clé d'idempotence. |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `site_id` | uuid | FK → `sites` |  |  |  |
| `edge_node_id` | uuid | FK → `edge_nodes` |  |  | Serveur Edge qui a collecté l'événement. |
| `attendance_device_id` | uuid | FK → `attendance_devices` |  |  |  |
| `sync_batch_id` | uuid | FK → `sync_batches` |  |  | Lot de synchronisation de transmission. |
| `employee_id` | uuid | FK → `employees` |  |  | Agent identifié (NULL tant que l'identifiant externe n'est pas rapproché). |
| `external_user_ref` | varchar(60) |  |  |  | Identifiant brut transmis par le terminal. |
| `event_type` | varchar(20) |  | oui |  | Entrée, sortie, pause, sortie autorisée... |
| `capture_method` | varchar(20) |  | oui |  | Méthode : biométrie (fingerprint/face), badge (rfid/nfc), pin, web, manual, import. |
| `occurred_at` | timestamptz |  | oui |  | Heure réelle du pointage (horloge source). |
| `received_at` | timestamptz |  | oui | now() | Heure de réception par le Cloud (distincte de occurred_at). |
| `device_sequence_number` | bigint |  |  |  | Numéro de séquence local du terminal (détection des trous et doublons). |
| `entered_by` | uuid | FK → `users` |  |  | Auteur d'une saisie manuelle. |
| `justification` | text |  |  |  | Motif obligatoire d'une saisie manuelle. |
| `import_reference` | varchar(100) |  |  |  |  |
| `payload` | jsonb |  | oui | '{}' | Données brutes reçues, conservées pour preuve. |
| `validation_status` | varchar(20) |  | oui | 'pending' | pending, valid, duplicate (doublon de pointage), unmatched (agent non identifié), rejected. |
| `processed_at` | timestamptz |  |  |  |  |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (capture_method IN ('fingerprint', 'face', 'rfid', 'nfc', 'pin', 'web', 'manual', 'import'))`
- Contrôle : `CHECK ((((capture_method) <> 'manual') OR ((entered_by IS NOT NULL) AND (COALESCE(justification, '') <> ''))))`
- Contrôle : `CHECK ((((capture_method) <> 'import') OR (import_reference IS NOT NULL)))`
- Contrôle : `CHECK (((employee_id IS NOT NULL) OR (external_user_ref IS NOT NULL)))`
- Contrôle : `CHECK (event_type IN ('check_in', 'check_out', 'break_start', 'break_end', 'authorized_exit', 'return', 'other'))`
- Contrôle : `CHECK (validation_status IN ('pending', 'valid', 'duplicate', 'unmatched', 'rejected'))`
- Unicité : `UNIQUE (organization_id, id)`
- Index : `CREATE UNIQUE INDEX attendance_events_device_seq_uq ON attendance_events (attendance_device_id, device_sequence_number) WHERE (device_sequence_number IS NOT NULL)`
- Index : `CREATE INDEX attendance_events_employee_idx ON attendance_events (organization_id, employee_id, occurred_at)`
- Index : `CREATE INDEX attendance_events_pending_idx ON attendance_events (organization_id, validation_status) WHERE ((validation_status)::text = ANY ((ARRAY['pending'::character varying, 'unmatched'::character varying])::text[]))`
- Déclencheurs : `attendance_events_immutable`
- Politiques RLS : `tenant_isolation`

</details>

### attendance_adjustments

*Table 🔒* — Corrections de présence : ajout d'un pointage oublié, annulation, changement d'heure, excuse. Toujours justifiées et autorisées par une autre personne que le demandeur (RG007).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `attendance_event_id` | uuid | FK → `attendance_events` |  |  | Pointage brut corrigé (NULL pour un ajout). |
| `work_date` | date |  | oui |  | Journée concernée. |
| `adjustment_type` | varchar(20) |  | oui |  |  |
| `corrected_occurred_at` | timestamptz |  |  |  | Heure retenue après correction. |
| `corrected_event_type` | varchar(20) |  |  |  |  |
| `reason` | text |  | oui |  | Justification obligatoire. |
| `supporting_document_id` | uuid | FK → `documents` |  |  |  |
| `status` | varchar(20) |  | oui | 'requested' | Statut (valeurs contrôlées, traduites par l'interface). |
| `requested_by` | uuid | FK → `users` | oui |  |  |
| `requested_at` | timestamptz |  | oui | now() |  |
| `decided_by` | uuid | FK → `users` |  |  | Valideur (différent du demandeur). |
| `decided_at` | timestamptz |  |  |  |  |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (adjustment_type IN ('add_event', 'void_event', 'change_time', 'change_type', 'excuse'))`
- Contrôle : `CHECK (adjustment_type IN ('add_event', 'excuse')) OR (attendance_event_id IS NOT NULL)))`
- Contrôle : `CHECK ((((adjustment_type) <> ALL ((ARRAY['add_event', 'change_time']))) OR (corrected_occurred_at IS NOT NULL)))`
- Contrôle : `CHECK ((((status) <> ALL ((ARRAY['approved', 'rejected']))) OR ((decided_by IS NOT NULL) AND (decided_at IS NOT NULL))))`
- Contrôle : `CHECK (((decided_by IS NULL) OR (decided_by <> requested_by)))`
- Contrôle : `CHECK ((reason <> ''))`
- Contrôle : `CHECK (status IN ('requested', 'approved', 'rejected', 'cancelled'))`
- Unicité : `UNIQUE (organization_id, id)`
- Déclencheurs : `attendance_adjustments_audit`
- Politiques RLS : `tenant_isolation`

</details>

### attendance_summaries

*Table 🔒* — Synthèse journalière calculée par le moteur de temps à partir des pointages, corrections, plannings, congés et missions. Un seul statut par agent et par jour (RG007).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `work_date` | date |  | oui |  |  |
| `shift_assignment_id` | uuid | FK → `shift_assignments` |  |  |  |
| `first_in_at` | timestamptz |  |  |  |  |
| `last_out_at` | timestamptz |  |  |  |  |
| `scheduled_minutes` | integer |  | oui | 0 | Temps théorique selon le planning. |
| `worked_minutes` | integer |  | oui | 0 | Temps effectivement travaillé retenu. |
| `late_minutes` | integer |  | oui | 0 |  |
| `early_leave_minutes` | integer |  | oui | 0 |  |
| `overtime_minutes` | integer |  | oui | 0 |  |
| `day_status` | varchar(20) |  | oui |  | Statut unique de la journée : un agent ne peut pas être à la fois présent et absent. |
| `computed_at` | timestamptz |  | oui | now() |  |
| `validated_by` | uuid | FK → `users` |  |  | Validation RH de la synthèse. |
| `validated_at` | timestamptz |  |  |  |  |
| `locked_by_payroll_period_id` | uuid | FK → `payroll_periods` |  |  | Période de paie qui a consommé cette synthèse (plus modifiable). |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (day_status IN ('present', 'late', 'absent', 'on_leave', 'on_mission', 'holiday', 'rest_day', 'incomplete', 'excused'))`
- Contrôle : `CHECK ((early_leave_minutes >= 0))`
- Contrôle : `CHECK ((late_minutes >= 0))`
- Contrôle : `CHECK ((overtime_minutes >= 0))`
- Contrôle : `CHECK ((scheduled_minutes >= 0))`
- Contrôle : `CHECK ((worked_minutes >= 0))`
- Unicité : `UNIQUE (organization_id, employee_id, work_date)`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### absence_records

*Table 🔒* — Absences constatées ou autorisées (sorties autorisées, absences injustifiées, maladie...).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `absence_reason_id` | uuid | FK → `reference_values` |  |  | Motif (reference_values, domaine absence_reason). |
| `start_at` | timestamptz |  | oui |  |  |
| `end_at` | timestamptz |  | oui |  |  |
| `is_justified` | boolean |  | oui | false |  |
| `is_paid` | boolean |  |  |  | Absence rémunérée ; NULL = selon règle du motif. |
| `supporting_document_id` | uuid | FK → `documents` |  |  |  |
| `leave_request_id` | uuid | FK → `leave_requests` |  |  |  |
| `comment` | text |  |  |  |  |
| `recorded_by` | uuid | FK → `users` |  |  |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((end_at > start_at))`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### overtime_records

*Table 🔒* — Heures supplémentaires et heures de garde à valider avant transmission à la paie. Les règles de calcul sont définies par l'institution.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `work_date` | date |  | oui |  |  |
| `minutes` | integer |  | oui |  |  |
| `overtime_type_id` | uuid | FK → `reference_values` |  |  | Nature (nuit, jour férié, garde...) - reference_values, domaine overtime_type. |
| `source` | varchar(20) |  | oui | 'computed' |  |
| `status` | varchar(20) |  | oui | 'pending' | Statut (valeurs contrôlées, traduites par l'interface). |
| `approved_by` | uuid | FK → `users` |  |  | Utilisateur ayant validé. |
| `approved_at` | timestamptz |  |  |  | Date de validation. |
| `payroll_period_id` | uuid | FK → `payroll_periods` |  |  | Période de paie où elles ont été payées. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((((status) <> ALL ((ARRAY['approved', 'paid']))) OR (approved_by IS NOT NULL)))`
- Contrôle : `CHECK ((minutes > 0))`
- Contrôle : `CHECK (source IN ('computed', 'declared'))`
- Contrôle : `CHECK (status IN ('pending', 'approved', 'rejected', 'paid'))`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

## Congés et permissions (M08)

### leave_types

*Table 🔒* — Types de congés et permissions paramétrables (annuel, circonstance, maternité/paternité, permission exceptionnelle, autorisation d'absence...).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `code` | varchar(30) |  | oui |  | Code court unique (dans l'institution). |
| `name` | i18n_text |  | oui |  | Libellé bilingue {fr, en}. |
| `category` | varchar(20) |  | oui |  | Famille de congé (pour les rapports et règles communes). |
| `is_paid` | boolean |  | oui | true |  |
| `tracks_balance` | boolean |  | oui | true | Le type est décompté d'un solde. |
| `accrual_method` | varchar(20) |  | oui | 'manual' | Mode d'acquisition des droits : attribution annuelle, acquisition mensuelle, par événement, manuelle. |
| `entitlement_days` | numeric(6,2) |  |  |  | Droit de référence (jours) - à fixer par l'institution, aucune valeur par défaut. |
| `day_count_method` | varchar(20) |  | oui | 'working_days' | Décompte en jours ouvrables, calendaires ou en heures. |
| `max_carry_over_days` | numeric(6,2) |  |  |  | Report maximal sur l'exercice suivant. |
| `max_consecutive_days` | numeric(6,2) |  |  |  |  |
| `min_service_months` | smallint |  |  |  | Ancienneté minimale requise. |
| `eligible_sex` | char(1) |  |  |  | Restriction éventuelle (selon règles applicables). |
| `requires_document` | boolean |  | oui | false |  |
| `allows_half_day` | boolean |  | oui | true |  |
| `workflow_definition_id` | uuid | FK → `workflow_definitions` |  |  | Circuit de validation propre au type (sinon circuit par défaut). |
| `valid_from` | date |  | oui | CURRENT_DATE | Début de validité. |
| `valid_to` | date |  |  |  | Fin de validité (NULL = en vigueur). |
| `is_active` | boolean |  | oui | true |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (accrual_method IN ('none', 'annual_grant', 'monthly_accrual', 'per_event', 'manual'))`
- Contrôle : `CHECK (category IN ('annual', 'circumstantial', 'maternity', 'paternity', 'sick', 'exceptional_permission', 'authorized_absence', 'unpaid', 'other'))`
- Contrôle : `CHECK (accrual_method IN ('none', 'manual', 'per_event')) OR (entitlement_days IS NOT NULL)))`
- Contrôle : `CHECK (day_count_method IN ('working_days', 'calendar_days', 'hours'))`
- Contrôle : `CHECK (eligible_sex IN ('M', 'F'))`
- Contrôle : `CHECK ((entitlement_days >= (0)))`
- Contrôle : `CHECK ((max_carry_over_days >= (0)))`
- Contrôle : `CHECK ((max_consecutive_days > (0)))`
- Contrôle : `CHECK ((min_service_months >= 0))`
- Unicité : `UNIQUE (organization_id, code)`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### leave_requests

*Table 🔒* — Demandes de congé et de permission. Circuit : agent -> avis chef de service -> contrôle RH -> décision de l'autorité (RG006, via workflow_instances).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `leave_type_id` | uuid | FK → `leave_types` | oui |  |  |
| `reference_number` | varchar(50) |  |  |  |  |
| `start_date` | date |  | oui |  | Date de début. |
| `end_date` | date |  | oui |  | Date de fin (NULL = en cours). |
| `start_half_day` | boolean |  | oui | false |  |
| `end_half_day` | boolean |  | oui | false |  |
| `days_requested` | numeric(6,2) |  | oui |  | Nombre de jours décomptés (calculé selon day_count_method, jours fériés exclus). |
| `reason` | text |  |  |  |  |
| `interim_employee_id` | uuid | FK → `employees` |  |  | Agent assurant l'intérim. |
| `supporting_document_id` | uuid | FK → `documents` |  |  |  |
| `decision_document_id` | uuid | FK → `documents` |  |  | Décision/autorisation générée (FR ou EN selon la langue de l'agent). |
| `status` | varchar(20) |  | oui | 'draft' | draft, submitted, in_review, approved, rejected, cancelled, interrupted (rappel anticipé). |
| `submitted_at` | timestamptz |  |  |  |  |
| `decided_at` | timestamptz |  |  |  |  |
| `decided_by` | uuid | FK → `users` |  |  |  |
| `actual_return_date` | date |  |  |  | Date effective de reprise. |
| `created_by` | uuid | FK → `users` |  |  | Utilisateur auteur de la création. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((end_date >= start_date))`
- Contrôle : `CHECK ((((status) <> ALL ((ARRAY['approved', 'rejected']))) OR ((decided_by IS NOT NULL) AND (decided_at IS NOT NULL))))`
- Contrôle : `CHECK ((interim_employee_id IS DISTINCT FROM employee_id))`
- Contrôle : `CHECK ((days_requested > (0)))`
- Contrôle : `CHECK (status IN ('draft', 'submitted', 'in_review', 'approved', 'rejected', 'cancelled', 'interrupted'))`
- Unicité : `UNIQUE (organization_id, id)`
- Exclusion (pas de chevauchement) : `EXCLUDE USING gist (employee_id WITH =, daterange(start_date, end_date, '[]') WITH &&) WHERE (status IN ('submitted', 'in_review', 'approved'))`
- Index : `CREATE UNIQUE INDEX leave_requests_ref_uq ON leave_requests (organization_id, reference_number) WHERE (reference_number IS NOT NULL)`
- Déclencheurs : `leave_requests_audit`
- Politiques RLS : `tenant_isolation`

</details>

### leave_balance_movements

*Table 🔒* — Registre (ajout seul) des droits et consommations de congés. Une erreur se corrige par un mouvement inverse (reversal/adjustment).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `leave_type_id` | uuid | FK → `leave_types` | oui |  |  |
| `leave_year` | smallint |  | oui |  | Exercice de rattachement des droits. |
| `movement_type` | varchar(20) |  | oui |  | grant/accrual (+), consumption (-), reversal (annulation d'une consommation), carry_over, expiry, adjustment. |
| `days` | numeric(6,2) |  | oui |  | Nombre de jours signé (+ crédit, - débit). |
| `leave_request_id` | uuid | FK → `leave_requests` |  |  | Demande à l'origine d'une consommation. |
| `effective_date` | date |  | oui |  |  |
| `reason` | text |  |  |  |  |
| `created_by` | uuid | FK → `users` |  |  | Utilisateur auteur de la création. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((((movement_type) <> 'consumption') OR ((days < (0)) AND (leave_request_id IS NOT NULL))))`
- Contrôle : `CHECK ((((movement_type) <> ALL ((ARRAY['grant', 'accrual', 'carry_over']))) OR (days > (0))))`
- Contrôle : `CHECK ((((movement_type) <> 'adjustment') OR (COALESCE(reason, '') <> '')))`
- Contrôle : `CHECK ((days <> (0)))`
- Contrôle : `CHECK (((leave_year >= 2000) AND (leave_year <= 2100)))`
- Contrôle : `CHECK (movement_type IN ('grant', 'accrual', 'consumption', 'reversal', 'carry_over', 'expiry', 'adjustment'))`
- Unicité : `UNIQUE (organization_id, id)`
- Index : `CREATE INDEX leave_movements_balance_idx ON leave_balance_movements (organization_id, employee_id, leave_type_id, leave_year)`
- Déclencheurs : `leave_balance_movements_append_only`
- Politiques RLS : `tenant_isolation`

</details>

### leave_balances

*Vue* — Soldes de congés par agent, type et exercice, recalculés à partir du registre des mouvements validés (RG013).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `organization_id` | uuid |  |  |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid |  |  |  | Dossier agent concerné. |
| `leave_type_id` | uuid |  |  |  |  |
| `leave_year` | smallint |  |  |  |  |
| `entitled_days` | numeric |  |  |  |  |
| `carried_over_days` | numeric |  |  |  |  |
| `taken_days` | numeric |  |  |  |  |
| `adjusted_days` | numeric |  |  |  |  |
| `balance_days` | numeric |  |  |  |  |

## Paie intégrée et avantages (M09, M10)

### salary_grids

*Table 🔒* — Grilles salariales versionnées dans le temps (à fournir par l'institution ; aucune valeur officielle pré-remplie).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `code` | varchar(30) |  | oui |  | Code court unique (dans l'institution). |
| `name` | i18n_text |  | oui |  | Libellé bilingue {fr, en}. |
| `currency` | currency_code | FK → `currencies` | oui |  |  |
| `legal_reference` | varchar(255) |  |  |  | Texte de référence (décret, arrêté, décision interne). |
| `valid_from` | date |  | oui |  | Date d'entrée en vigueur de la grille. |
| `valid_to` | date |  |  |  | Fin de validité (NULL = en vigueur). |
| `status` | varchar(20) |  | oui | 'draft' | Une grille active doit avoir été approuvée. |
| `approved_by` | uuid | FK → `users` |  |  | Utilisateur ayant validé. |
| `approved_at` | timestamptz |  |  |  | Date de validation. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((valid_to IS NULL) OR (valid_to >= valid_from)))`
- Contrôle : `CHECK ((((status) <> 'active') OR (approved_by IS NOT NULL)))`
- Contrôle : `CHECK (status IN ('draft', 'active', 'retired'))`
- Unicité : `UNIQUE (organization_id, code, valid_from)`
- Unicité : `UNIQUE (organization_id, id)`
- Déclencheurs : `salary_grids_audit`
- Politiques RLS : `tenant_isolation`

</details>

### salary_scales

*Table 🔒* — Barème : montant de base par grade et échelon dans une grille.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `salary_grid_id` | uuid | FK → `salary_grids` | oui |  |  |
| `job_grade_id` | uuid | FK → `job_grades` | oui |  |  |
| `step` | smallint |  | oui | 1 | Échelon. |
| `base_amount` | money_amount |  | oui |  | Salaire de base mensuel dans la devise de la grille. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((base_amount) >= (0)))`
- Contrôle : `CHECK ((step > 0))`
- Unicité : `UNIQUE (organization_id, id)`
- Unicité : `UNIQUE (salary_grid_id, job_grade_id, step)`
- Déclencheurs : `salary_scales_audit`
- Politiques RLS : `tenant_isolation`

</details>

### payroll_components

*Table 🔒* — Rubriques de paie : salaire de base, primes (fonction, responsabilité, rendement), indemnités (transport, logement), avantages, retenues, cotisations, impôts. Libellés bilingues repris sur les bulletins.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `code` | varchar(30) |  | oui |  | Code court unique (dans l'institution). |
| `name` | i18n_text |  | oui |  | Libellé bilingue {fr, en}. |
| `component_type` | varchar(30) |  | oui |  | Catégorie fonctionnelle (détermine le sens dans la formule brut/net). |
| `is_taxable` | boolean |  | oui | false | Entre dans l'assiette imposable. |
| `is_contributory` | boolean |  | oui | false | Entre dans l'assiette des cotisations. |
| `is_recurring` | boolean |  | oui | true | Rubrique mensuelle récurrente (sinon exceptionnelle). |
| `affects_net` | boolean |  | oui | true | Impacte le net à payer (faux pour les charges patronales et rubriques informatives). |
| `display_order` | smallint |  | oui | 0 |  |
| `payslip_section` | varchar(20) |  | oui | 'earnings' | Section d'affichage sur le bulletin. |
| `accounting_code` | varchar(30) |  |  |  | Imputation comptable/budgétaire pour les exports. |
| `is_active` | boolean |  | oui | true |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((((component_type) <> ALL ((ARRAY['employer_contribution', 'informational']))) OR (NOT affects_net)))`
- Contrôle : `CHECK (component_type IN ('base_salary', 'bonus', 'allowance', 'benefit_in_kind', 'deduction', 'employee_contribution', 'employer_contribution', 'tax', 'advance_recovery', 'informational'))`
- Contrôle : `CHECK (payslip_section IN ('earnings', 'deductions', 'employer', 'info'))`
- Unicité : `UNIQUE (organization_id, code)`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### payroll_rules

*Table 🔒* — Règles de calcul VERSIONNÉES par rubrique et période d'application (RG011). Une version active n'est jamais modifiée : on crée une nouvelle version.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `payroll_component_id` | uuid | FK → `payroll_components` | oui |  |  |
| `version` | integer |  | oui |  | Numéro de version de la règle pour la rubrique. |
| `calculation_method` | varchar(20) |  | oui |  | fixed_amount (montant fixe), percentage (taux x assiette), grid_lookup (barème grade/échelon), bracket_scale (barème par tranches, ex. impôt), per_unit (par jour/heure/garde), formula (expression évaluée par le moteur), manual_input (saisie). |
| `parameters` | jsonb |  | oui | '{}' | Paramètres de la méthode : montant, taux, tranches [{from,to,rate}], plafonds, planchers, expression... |
| `conditions` | jsonb |  | oui | '{}' | Conditions d'application : types de contrat, catégories, grades, sites... ({} = tous les agents). |
| `base_component_codes` | text[] |  |  |  | Rubriques composant l'assiette (pour percentage/bracket_scale). |
| `calculation_sequence` | smallint |  | oui | 100 | Ordre de calcul (les assiettes avant les rubriques qui en dépendent). |
| `rounding_mode` | varchar(20) |  | oui | 'half_up' |  |
| `valid_from` | date |  | oui |  | Début de validité. |
| `valid_to` | date |  |  |  | Fin de validité (NULL = en vigueur). |
| `legal_reference` | varchar(255) |  |  |  | Texte justifiant la règle. |
| `status` | varchar(20) |  | oui | 'draft' | Statut (valeurs contrôlées, traduites par l'interface). |
| `created_by` | uuid | FK → `users` |  |  | Utilisateur auteur de la création. |
| `approved_by` | uuid | FK → `users` |  |  | Valideur de la règle, distinct de son auteur. |
| `approved_at` | timestamptz |  |  |  | Date de validation. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (calculation_method IN ('fixed_amount', 'percentage', 'grid_lookup', 'bracket_scale', 'per_unit', 'formula', 'manual_input'))`
- Contrôle : `CHECK (((valid_to IS NULL) OR (valid_to >= valid_from)))`
- Contrôle : `CHECK ((((status) = 'draft') OR ((approved_by IS NOT NULL) AND (approved_by IS DISTINCT FROM created_by))))`
- Contrôle : `CHECK (rounding_mode IN ('half_up', 'half_even', 'up', 'down'))`
- Contrôle : `CHECK (status IN ('draft', 'active', 'retired'))`
- Contrôle : `CHECK ((version > 0))`
- Unicité : `UNIQUE (organization_id, id)`
- Unicité : `UNIQUE (payroll_component_id, version)`
- Exclusion (pas de chevauchement) : `EXCLUDE USING gist (payroll_component_id WITH =, md5((conditions)) WITH =, daterange(valid_from, valid_to, '[]') WITH &&) WHERE (((status) = 'active'))`
- Déclencheurs : `payroll_rules_audit`, `payroll_rules_immutable`
- Politiques RLS : `tenant_isolation`

</details>

### employee_compensations

*Table 🔒* — Éléments de rémunération individuels (primes, indemnités, retenues récurrentes) attribués à un agent sur une période. Historisés (RG010).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `employment_contract_id` | uuid | FK → `employment_contracts` |  |  | Relation d'emploi concernée. |
| `payroll_component_id` | uuid | FK → `payroll_components` | oui |  |  |
| `amount` | money_amount |  |  |  | Montant fixe individuel (si la règle l'exige). |
| `rate` | numeric(9,6) |  |  |  | Taux individuel. |
| `quantity` | numeric(10,2) |  |  |  | Quantité (jours, heures, gardes). |
| `currency` | currency_code | FK → `currencies` |  |  |  |
| `start_date` | date |  | oui |  | Date de début. |
| `end_date` | date |  |  |  | Date de fin (NULL = en cours). |
| `source` | varchar(20) |  | oui | 'decision' | Origine : contrat, décision, grille, mission, saisie, import. |
| `decision_reference` | varchar(100) |  |  |  |  |
| `status` | varchar(20) |  | oui | 'pending' | Statut (valeurs contrôlées, traduites par l'interface). |
| `created_by` | uuid | FK → `users` |  |  | Utilisateur auteur de la création. |
| `approved_by` | uuid | FK → `users` |  |  | Valideur distinct de l'auteur. |
| `approved_at` | timestamptz |  |  |  | Date de validation. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((end_date IS NULL) OR (end_date >= start_date)))`
- Contrôle : `CHECK (((amount IS NOT NULL) OR (rate IS NOT NULL) OR (quantity IS NOT NULL)))`
- Contrôle : `CHECK ((((status) <> 'active') OR ((approved_by IS NOT NULL) AND (approved_by IS DISTINCT FROM created_by))))`
- Contrôle : `CHECK (source IN ('contract', 'decision', 'grid', 'mission', 'manual', 'import'))`
- Contrôle : `CHECK (status IN ('pending', 'active', 'ended', 'cancelled'))`
- Unicité : `UNIQUE (organization_id, id)`
- Exclusion (pas de chevauchement) : `EXCLUDE USING gist (employee_id WITH =, payroll_component_id WITH =, daterange(start_date, end_date, '[]') WITH &&) WHERE (status IN ('pending', 'active'))`
- Déclencheurs : `employee_compensations_audit`
- Politiques RLS : `tenant_isolation`

</details>

### employee_payment_methods

*Table 🔒* — Modes de paiement de l'agent (banque, mobile money...). Numéro de compte chiffré par l'application ; seuls les 4 derniers chiffres sont lisibles.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `method` | varchar(20) |  | oui |  |  |
| `provider_name` | varchar(100) |  |  |  |  |
| `account_holder_name` | varchar(150) |  |  |  |  |
| `account_number_encrypted` | text |  |  |  | Numéro de compte/téléphone chiffré (clé applicative). |
| `account_number_last4` | varchar(4) |  |  |  | 4 derniers caractères pour affichage. |
| `currency` | currency_code | FK → `currencies` |  |  |  |
| `is_default` | boolean |  | oui | true |  |
| `valid_from` | date |  | oui | CURRENT_DATE | Début de validité. |
| `valid_to` | date |  |  |  | Fin de validité (NULL = en vigueur). |
| `verified_by` | uuid | FK → `users` |  |  | Contrôle des coordonnées bancaires (anti-fraude). |
| `verified_at` | timestamptz |  |  |  |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (method IN ('cash', 'cheque')) OR (account_number_encrypted IS NOT NULL)))`
- Contrôle : `CHECK (method IN ('bank_transfer', 'mobile_money', 'cash', 'cheque'))`
- Unicité : `UNIQUE (organization_id, id)`
- Index : `CREATE UNIQUE INDEX employee_payment_methods_default_uq ON employee_payment_methods (employee_id) WHERE (is_default AND (valid_to IS NULL))`
- Déclencheurs : `employee_payment_methods_audit`
- Politiques RLS : `tenant_isolation`

</details>

### payroll_periods

*Table 🔒* — Périodes de paie (ex. 2026-11). Ouverte -> verrouillée (plus de saisie de variables) -> clôturée.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `code` | varchar(20) |  | oui |  | Libellé court, ex. 2026-11. |
| `frequency` | varchar(20) |  | oui | 'monthly' | monthly ou off_cycle (paie hors cycle : rappels, décomptes finaux). |
| `period_start` | date |  | oui |  |  |
| `period_end` | date |  | oui |  |  |
| `payment_date` | date |  |  |  |  |
| `attendance_cutoff_date` | date |  |  |  | Date limite de prise en compte des présences. |
| `status` | varchar(20) |  | oui | 'open' | open, locked, closed. |
| `closed_by` | uuid | FK → `users` |  |  |  |
| `closed_at` | timestamptz |  |  |  |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((period_end >= period_start))`
- Contrôle : `CHECK ((((status) = 'closed') = (closed_at IS NOT NULL)))`
- Contrôle : `CHECK (frequency IN ('monthly', 'off_cycle'))`
- Contrôle : `CHECK (status IN ('open', 'locked', 'closed'))`
- Unicité : `UNIQUE (organization_id, code)`
- Unicité : `UNIQUE (organization_id, id)`
- Exclusion (pas de chevauchement) : `EXCLUDE USING gist (organization_id WITH =, daterange(period_start, period_end, '[]') WITH &&) WHERE (((frequency) = 'monthly'))`
- Politiques RLS : `tenant_isolation`

</details>

### payroll_runs

*Table 🔒* — Exécutions de paie d'une période : paie normale, complémentaire, régularisation, décompte final, simulation. Une exécution clôturée conserve l'instantané des paramètres utilisés (RG018).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `payroll_period_id` | uuid | FK → `payroll_periods` | oui |  |  |
| `run_number` | smallint |  | oui | 1 | Numéro d'ordre dans la période. |
| `run_type` | varchar(20) |  | oui |  | regular, supplementary, regularization, final_settlement, simulation (jamais approuvable). |
| `scope` | jsonb |  | oui | '{}' | Population calculée (filtres : unités, sites, catégories ; {} = tous). |
| `status` | varchar(20) |  | oui | 'draft' | draft -> calculating -> calculated -> under_review -> approved -> closed ; cancelled. |
| `prepared_by` | uuid | FK → `users` | oui |  | Préparateur de la paie. |
| `calculated_at` | timestamptz |  |  |  |  |
| `approved_by` | uuid | FK → `users` |  |  | Valideur final, obligatoirement différent du préparateur. |
| `approved_at` | timestamptz |  |  |  | Date de validation. |
| `closed_by` | uuid | FK → `users` |  |  |  |
| `closed_at` | timestamptz |  |  |  |  |
| `parameters_snapshot` | jsonb |  |  |  | Instantané JSON des grilles, règles, taux de change et paramètres utilisés (obligatoire à la clôture). |
| `inputs_checksum` | char(64) |  |  |  | Empreinte des données d'entrée (contrôle d'intégrité / non-recalcul). |
| `employee_count` | integer |  |  |  |  |
| `total_gross` | money_amount |  |  |  |  |
| `total_net` | money_amount |  |  |  |  |
| `total_employer_cost` | money_amount |  |  |  | Coût total employeur (brut + charges patronales). |
| `currency` | currency_code | FK → `currencies` | oui |  |  |
| `notes` | text |  |  |  |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((approved_by IS NULL) OR (approved_by <> prepared_by)))`
- Contrôle : `CHECK ((((status) <> ALL ((ARRAY['approved', 'closed']))) OR ((approved_by IS NOT NULL) AND (approved_at IS NOT NULL))))`
- Contrôle : `CHECK ((((status) <> 'closed') OR ((closed_at IS NOT NULL) AND (parameters_snapshot IS NOT NULL))))`
- Contrôle : `CHECK ((((run_type) <> 'simulation') OR ((status) <> ALL ((ARRAY['approved', 'closed'])))))`
- Contrôle : `CHECK (run_type IN ('regular', 'supplementary', 'regularization', 'final_settlement', 'simulation'))`
- Contrôle : `CHECK (status IN ('draft', 'calculating', 'calculated', 'under_review', 'approved', 'closed', 'cancelled'))`
- Unicité : `UNIQUE (id, payroll_period_id, run_type)`
- Unicité : `UNIQUE (organization_id, id)`
- Unicité : `UNIQUE (payroll_period_id, run_number)`
- Déclencheurs : `payroll_runs_audit`, `payroll_runs_guard`
- Politiques RLS : `tenant_isolation`

</details>

### payroll_run_items

*Table 🔒* — Résultat de paie par agent et par exécution (une ligne = un futur bulletin). Le net est contrôlé par la formule générale.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `payroll_run_id` | uuid | FK → `payroll_runs` | oui |  |  |
| `payroll_period_id` | uuid | FK → `payroll_runs` | oui |  | Copie contrôlée de la période de l'exécution (permet l'unicité RG012). |
| `run_type` | varchar(20) | FK → `payroll_runs` | oui |  | Copie contrôlée du type d'exécution. |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `employment_contract_id` | uuid | FK → `employment_contracts` | oui |  | Relation d'emploi payée. |
| `currency` | currency_code | FK → `currencies` | oui |  |  |
| `gross_amount` | money_amount |  | oui | 0 | Brut = base + primes + indemnités (+ avantages imposables selon règles). |
| `total_deductions` | money_amount |  | oui | 0 | Retenues (dont remboursements d'avances). |
| `total_employee_contributions` | money_amount |  | oui | 0 | Cotisations salariales. |
| `total_taxes` | money_amount |  | oui | 0 | Impôts et prélèvements. |
| `net_amount` | money_amount |  | oui | 0 | Net à payer (contrôlé par CHECK). |
| `total_employer_contributions` | money_amount |  | oui | 0 | Charges patronales (hors net). |
| `worked_days` | numeric(5,2) |  |  |  |  |
| `previous_net_amount` | money_amount |  |  |  | Net de la période précédente (détection des variations anormales). |
| `anomaly_flags` | jsonb |  | oui | '[]' | Anomalies détectées : variation > seuil, net négatif, absence de mode de paiement, doublon... |
| `status` | varchar(20) |  | oui | 'calculated' | excluded = retiré de l'exécution (ex. dossier incomplet). |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((net_amount) = ((((gross_amount) - (total_deductions)) - (total_employee_contributions)) - (total_taxes))))`
- Contrôle : `CHECK (status IN ('calculated', 'flagged', 'validated', 'excluded', 'cancelled'))`
- Unicité : `UNIQUE (organization_id, id)`
- Unicité : `UNIQUE (payroll_run_id, employee_id, employment_contract_id)`
- Index : `CREATE UNIQUE INDEX payroll_run_items_no_double_pay ON payroll_run_items (organization_id, payroll_period_id, employee_id, employment_contract_id) WHERE (((run_type)::text = 'regular'::text) AND ((status)::text <> ALL ((ARRAY['cancelled'::character varying, 'excluded'::character varying])::text[])))`
- Déclencheurs : `payroll_run_items_lock`
- Politiques RLS : `tenant_isolation`

</details>

### payroll_calculations

*Table 🔒* — Détail ligne à ligne du calcul (une ligne par rubrique) : assiette, taux, quantité, montant, version de règle utilisée et sa copie. Permet d'expliquer et de reproduire chaque bulletin.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `payroll_run_item_id` | uuid | FK → `payroll_run_items` | oui |  |  |
| `payroll_component_id` | uuid | FK → `payroll_components` | oui |  |  |
| `payroll_rule_id` | uuid | FK → `payroll_rules` |  |  | Version exacte de la règle appliquée (RG011). |
| `employee_compensation_id` | uuid | FK → `employee_compensations` |  |  | Élément individuel ayant alimenté la ligne. |
| `payroll_adjustment_id` | uuid | FK → `payroll_adjustments` |  |  |  |
| `calculation_sequence` | smallint |  | oui |  |  |
| `component_code` | varchar(30) |  | oui |  | Code de la rubrique au moment du calcul (figé). |
| `component_type` | varchar(30) |  | oui |  |  |
| `label` | i18n_text |  | oui |  | Libellé bilingue figé, imprimé sur le bulletin. |
| `base_amount` | money_amount |  |  |  | Assiette. |
| `rate` | numeric(9,6) |  |  |  |  |
| `quantity` | numeric(10,2) |  |  |  |  |
| `amount` | money_amount |  | oui |  | Montant signé dans la devise de paie. |
| `currency` | currency_code | FK → `currencies` | oui |  |  |
| `original_amount` | money_amount |  |  |  | Montant avant conversion de devise (ex. prime en USD payée en CDF). |
| `original_currency` | currency_code | FK → `currencies` |  |  |  |
| `currency_rate_id` | uuid | FK → `currency_rates` |  |  | Taux de change appliqué. |
| `rule_snapshot` | jsonb |  |  |  | Copie de la règle (méthode, paramètres) au moment du calcul. |
| `details` | jsonb |  | oui | '{}' | Trace du calcul (tranches appliquées, plafonds, arrondis). |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((payroll_rule_id IS NULL) OR (rule_snapshot IS NOT NULL)))`
- Contrôle : `CHECK (((original_currency IS NULL) OR ((original_amount IS NOT NULL) AND (currency_rate_id IS NOT NULL))))`
- Unicité : `UNIQUE (organization_id, id)`
- Index : `CREATE INDEX payroll_calculations_item_idx ON payroll_calculations (payroll_run_item_id, calculation_sequence)`
- Déclencheurs : `payroll_calculations_lock`
- Politiques RLS : `tenant_isolation`

</details>

### payroll_adjustments

*Table 🔒* — Régularisations, rappels, avances et retenues exceptionnelles. Seul moyen de corriger une paie clôturée (§4.2.E) : la correction s'applique sur une période ultérieure, justifiée et approuvée.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `payroll_component_id` | uuid | FK → `payroll_components` | oui |  |  |
| `origin_run_item_id` | uuid | FK → `payroll_run_items` |  |  | Bulletin erroné à l'origine de la régularisation. |
| `target_period_id` | uuid | FK → `payroll_periods` | oui |  | Période sur laquelle la régularisation sera payée/retenue. |
| `applied_run_item_id` | uuid | FK → `payroll_run_items` |  |  | Ligne de paie où elle a été effectivement appliquée. |
| `adjustment_type` | varchar(20) |  | oui |  | arrears (rappel), correction, recovery (trop-perçu), exceptional_bonus, advance (avance sur salaire). |
| `amount` | money_amount |  | oui |  |  |
| `currency` | currency_code | FK → `currencies` | oui |  |  |
| `installments` | smallint |  | oui | 1 | Nombre d'échéances de récupération (avances). |
| `reason` | text |  | oui |  |  |
| `supporting_document_id` | uuid | FK → `documents` |  |  |  |
| `status` | varchar(20) |  | oui | 'requested' | Statut (valeurs contrôlées, traduites par l'interface). |
| `requested_by` | uuid | FK → `users` | oui |  |  |
| `approved_by` | uuid | FK → `users` |  |  | Valideur distinct du demandeur. |
| `approved_at` | timestamptz |  |  |  | Date de validation. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (adjustment_type IN ('arrears', 'correction', 'recovery', 'exceptional_bonus', 'advance'))`
- Contrôle : `CHECK (((amount) <> (0)))`
- Contrôle : `CHECK (((approved_by IS NULL) OR (approved_by <> requested_by)))`
- Contrôle : `CHECK ((((status) <> ALL ((ARRAY['approved', 'applied']))) OR (approved_by IS NOT NULL)))`
- Contrôle : `CHECK ((((status) <> 'applied') OR (applied_run_item_id IS NOT NULL)))`
- Contrôle : `CHECK ((installments > 0))`
- Contrôle : `CHECK ((reason <> ''))`
- Contrôle : `CHECK (status IN ('requested', 'approved', 'rejected', 'applied', 'cancelled'))`
- Unicité : `UNIQUE (organization_id, id)`
- Déclencheurs : `payroll_adjustments_audit`
- Politiques RLS : `tenant_isolation`

</details>

### payroll_approvals

*Table 🔒* — Validations successives d'une exécution (ex. 1 = contrôle RH, 2 = contrôle financier, 3 = autorité). Journal en ajout seul.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `payroll_run_id` | uuid | FK → `payroll_runs` | oui |  |  |
| `approval_level` | smallint |  | oui |  | Niveau de validation. |
| `level_name` | i18n_text |  | oui |  | Libellé du niveau (bilingue). |
| `approver_user_id` | uuid | FK → `users` | oui |  |  |
| `decision` | varchar(20) |  | oui |  |  |
| `comment` | text |  |  |  | Obligatoire en cas de rejet ou de renvoi. |
| `totals_snapshot` | jsonb |  |  |  | Totaux vus par le valideur au moment de sa décision. |
| `decided_at` | timestamptz |  | oui | now() |  |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((approval_level > 0))`
- Contrôle : `CHECK ((((decision) = 'approved') OR (COALESCE(comment, '') <> '')))`
- Contrôle : `CHECK (decision IN ('approved', 'rejected', 'returned'))`
- Unicité : `UNIQUE (organization_id, id)`
- Déclencheurs : `payroll_approvals_append_only`
- Politiques RLS : `tenant_isolation`

</details>

### payslips

*Table 🔒* — Bulletins de paie générés (PDF stocké dans documents), dans la langue de l'agent ; une version FR et EN peut coexister pour un même numéro.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `payroll_run_item_id` | uuid | FK → `payroll_run_items` | oui |  |  |
| `payslip_number` | varchar(50) |  | oui |  | Numéro du bulletin (identique dans les deux langues). |
| `language` | locale_code | FK → `languages` | oui |  | Langue du bulletin. |
| `document_id` | uuid | FK → `documents` |  |  |  |
| `issued_at` | timestamptz |  | oui | now() |  |
| `is_published_to_employee` | boolean |  | oui | false | Visible dans le portail agent. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Unicité : `UNIQUE (organization_id, id)`
- Unicité : `UNIQUE (organization_id, payslip_number, language)`
- Unicité : `UNIQUE (payroll_run_item_id, language)`
- Politiques RLS : `tenant_isolation`

</details>

### payroll_sync_waivers

*Table 🔒* — Dérogation justifiée permettant de clôturer une paie alors qu'un serveur Edge n'a pas transmis tous ses pointages de la période (panne, site inaccessible).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `payroll_period_id` | uuid | FK → `payroll_periods` | oui |  |  |
| `edge_node_id` | uuid | FK → `edge_nodes` | oui |  |  |
| `reason` | text |  | oui |  |  |
| `approved_by` | uuid | FK → `users` | oui |  | Utilisateur ayant validé. |
| `approved_at` | timestamptz |  | oui | now() | Date de validation. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((reason <> ''))`
- Unicité : `UNIQUE (organization_id, id)`
- Unicité : `UNIQUE (payroll_period_id, edge_node_id)`
- Déclencheurs : `payroll_sync_waivers_audit`
- Politiques RLS : `tenant_isolation`

</details>

### payment_batches

*Table 🔒* — Lots de paiement (ordre de virement, fichier banque/mobile money) issus d'une paie approuvée.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `payroll_run_id` | uuid | FK → `payroll_runs` | oui |  |  |
| `batch_number` | varchar(50) |  | oui |  |  |
| `method` | varchar(20) |  | oui |  |  |
| `provider_name` | varchar(100) |  |  |  |  |
| `currency` | currency_code | FK → `currencies` | oui |  |  |
| `total_amount` | money_amount |  | oui |  |  |
| `record_count` | integer |  | oui |  |  |
| `file_document_id` | uuid | FK → `documents` |  |  | Fichier exporté vers la banque ou l'opérateur. |
| `file_checksum` | char(64) |  |  |  | Empreinte du fichier transmis (preuve). |
| `status` | varchar(20) |  | oui | 'prepared' | Statut (valeurs contrôlées, traduites par l'interface). |
| `prepared_by` | uuid | FK → `users` | oui |  |  |
| `approved_by` | uuid | FK → `users` |  |  | Valideur distinct du préparateur. |
| `sent_at` | timestamptz |  |  |  |  |
| `confirmed_at` | timestamptz |  |  |  |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((approved_by IS NULL) OR (approved_by <> prepared_by)))`
- Contrôle : `CHECK (status IN ('prepared', 'cancelled')) OR (approved_by IS NOT NULL)))`
- Contrôle : `CHECK (method IN ('bank_transfer', 'mobile_money', 'cash', 'cheque'))`
- Contrôle : `CHECK ((record_count >= 0))`
- Contrôle : `CHECK (status IN ('prepared', 'approved', 'sent', 'confirmed', 'partially_failed', 'failed', 'cancelled'))`
- Contrôle : `CHECK (((total_amount) >= (0)))`
- Unicité : `UNIQUE (organization_id, batch_number)`
- Unicité : `UNIQUE (organization_id, id)`
- Déclencheurs : `payment_batches_audit`
- Politiques RLS : `tenant_isolation`

</details>

### payment_records

*Table 🔒* — Paiement individuel d'une ligne de paie et son résultat (retour banque/opérateur). Un seul paiement actif par ligne de paie.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `payment_batch_id` | uuid | FK → `payment_batches` | oui |  |  |
| `payroll_run_item_id` | uuid | FK → `payroll_run_items` | oui |  |  |
| `employee_payment_method_id` | uuid | FK → `employee_payment_methods` |  |  |  |
| `amount` | money_amount |  | oui |  |  |
| `currency` | currency_code | FK → `currencies` | oui |  |  |
| `status` | varchar(20) |  | oui | 'pending' | pending, paid, failed, returned (rejeté après paiement), cancelled. |
| `external_reference` | varchar(100) |  |  |  | Référence de transaction de la banque ou de l'opérateur. |
| `failure_reason` | text |  |  |  |  |
| `paid_at` | timestamptz |  |  |  |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((amount) > (0)))`
- Contrôle : `CHECK ((((status) <> 'paid') OR (paid_at IS NOT NULL)))`
- Contrôle : `CHECK (status IN ('pending', 'paid', 'failed', 'returned', 'cancelled'))`
- Unicité : `UNIQUE (organization_id, id)`
- Index : `CREATE UNIQUE INDEX payment_records_no_double_payment ON payment_records (payroll_run_item_id) WHERE ((status)::text = ANY ((ARRAY['pending'::character varying, 'paid'::character varying])::text[]))`
- Déclencheurs : `payment_records_audit`
- Politiques RLS : `tenant_isolation`

</details>

## Recrutement, formations et compétences (M04, M11)

### recruitment_plans

*Table 🔒* — Plans de recrutement (planification stratégique des effectifs).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `code` | varchar(30) |  | oui |  | Code court unique (dans l'institution). |
| `name` | i18n_text |  | oui |  | Libellé bilingue {fr, en}. |
| `fiscal_year` | smallint |  | oui |  |  |
| `status` | varchar(20) |  | oui | 'draft' | Statut (valeurs contrôlées, traduites par l'interface). |
| `approved_by` | uuid | FK → `users` |  |  | Utilisateur ayant validé. |
| `approved_at` | timestamptz |  |  |  | Date de validation. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (status IN ('draft', 'submitted', 'approved', 'closed'))`
- Unicité : `UNIQUE (organization_id, code)`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### recruitment_needs

*Table 🔒* — Besoins en personnel identifiés puis validés (étapes 1-2 du workflow de recrutement).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `recruitment_plan_id` | uuid | FK → `recruitment_plans` |  |  |  |
| `department_id` | uuid | FK → `departments` | oui |  |  |
| `position_id` | uuid | FK → `positions` |  |  |  |
| `province_id` | uuid | FK → `provinces` |  |  | Province du besoin (analyse des besoins par province). |
| `headcount` | smallint |  | oui |  | Nombre de personnes à recruter. |
| `justification` | text |  | oui |  |  |
| `priority` | varchar(10) |  | oui | 'medium' |  |
| `status` | varchar(20) |  | oui | 'identified' | Statut (valeurs contrôlées, traduites par l'interface). |
| `validated_by` | uuid | FK → `users` |  |  |  |
| `validated_at` | timestamptz |  |  |  |  |
| `requested_by` | uuid | FK → `users` |  |  |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((headcount > 0))`
- Contrôle : `CHECK (priority IN ('low', 'medium', 'high', 'critical'))`
- Contrôle : `CHECK (status IN ('identified', 'validated', 'rejected', 'in_recruitment', 'filled', 'cancelled'))`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### recruitment_offers

*Table 🔒* — Offres d'emploi publiées (texte bilingue).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `recruitment_need_id` | uuid | FK → `recruitment_needs` |  |  |  |
| `position_id` | uuid | FK → `positions` |  |  |  |
| `reference_number` | varchar(50) |  | oui |  |  |
| `title` | i18n_text |  | oui |  | Intitulé bilingue {fr, en}. |
| `description` | i18n_text |  | oui |  |  |
| `requirements` | i18n_text |  |  |  |  |
| `contract_type_id` | uuid | FK → `contract_types` |  |  |  |
| `site_id` | uuid | FK → `sites` |  |  |  |
| `openings` | smallint |  | oui | 1 | Nombre de postes ouverts. |
| `published_at` | timestamptz |  |  |  |  |
| `closes_at` | timestamptz |  |  |  |  |
| `status` | varchar(20) |  | oui | 'draft' | Statut (valeurs contrôlées, traduites par l'interface). |
| `created_by` | uuid | FK → `users` |  |  | Utilisateur auteur de la création. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((closes_at IS NULL) OR (published_at IS NULL) OR (closes_at > published_at)))`
- Contrôle : `CHECK ((openings > 0))`
- Contrôle : `CHECK (status IN ('draft', 'published', 'closed', 'selection', 'completed', 'cancelled'))`
- Unicité : `UNIQUE (organization_id, id)`
- Unicité : `UNIQUE (organization_id, reference_number)`
- Politiques RLS : `tenant_isolation`

</details>

### candidates

*Table 🔒* — Candidats d'une institution (identité dans people, réutilisée si le candidat est engagé).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `person_id` | uuid | FK → `people` | oui |  |  |
| `email` | citext |  |  |  |  |
| `phone` | varchar(30) |  |  |  |  |
| `highest_degree` | varchar(150) |  |  |  |  |
| `years_of_experience` | numeric(4,1) |  |  |  |  |
| `cv_document_id` | uuid | FK → `documents` |  |  |  |
| `consent_given_at` | timestamptz |  |  |  | Consentement au traitement des données de candidature. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((years_of_experience >= (0)))`
- Unicité : `UNIQUE (organization_id, id)`
- Unicité : `UNIQUE (organization_id, person_id)`
- Politiques RLS : `tenant_isolation`

</details>

### applications

*Table 🔒* — Candidatures à une offre, de la réception à l'engagement (création automatique du dossier agent).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `recruitment_offer_id` | uuid | FK → `recruitment_offers` | oui |  |  |
| `candidate_id` | uuid | FK → `candidates` | oui |  |  |
| `submitted_at` | timestamptz |  | oui | now() |  |
| `status` | varchar(20) |  | oui | 'received' | Statut (valeurs contrôlées, traduites par l'interface). |
| `total_score` | numeric(6,2) |  |  |  | Note consolidée des évaluations. |
| `final_rank` | smallint |  |  |  | Classement final. |
| `decision_by` | uuid | FK → `users` |  |  |  |
| `decision_at` | timestamptz |  |  |  |  |
| `hired_employee_id` | uuid | FK → `employees` |  |  | Dossier agent créé à l'engagement. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((((status) <> 'hired') OR (hired_employee_id IS NOT NULL)))`
- Contrôle : `CHECK ((final_rank > 0))`
- Contrôle : `CHECK (status IN ('received', 'shortlisted', 'rejected', 'tested', 'interviewed', 'ranked', 'selected', 'hired', 'withdrawn'))`
- Unicité : `UNIQUE (organization_id, id)`
- Unicité : `UNIQUE (recruitment_offer_id, candidate_id)`
- Politiques RLS : `tenant_isolation`

</details>

### candidate_evaluations

*Table 🔒* — Présélection, tests et entretiens des candidats.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `application_id` | uuid | FK → `applications` | oui |  |  |
| `evaluation_type` | varchar(20) |  | oui |  |  |
| `scheduled_at` | timestamptz |  |  |  |  |
| `evaluator_user_id` | uuid | FK → `users` |  |  |  |
| `score` | numeric(6,2) |  |  |  |  |
| `max_score` | numeric(6,2) |  |  |  |  |
| `comment` | text |  |  |  |  |
| `evaluated_at` | timestamptz |  |  |  |  |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((score IS NULL) OR (max_score IS NULL) OR (score <= max_score)))`
- Contrôle : `CHECK (evaluation_type IN ('screening', 'written_test', 'practical_test', 'interview'))`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### competencies

*Table 🔒* — Référentiel des compétences (épidémiologie, surveillance, PCI, laboratoire, gestion des urgences, données sanitaires, cybersécurité...). NULL = référentiel national.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` |  |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `code` | varchar(50) |  | oui |  | Code court unique (dans l'institution). |
| `name` | i18n_text |  | oui |  | Libellé bilingue {fr, en}. |
| `domain_code` | varchar(50) |  |  |  | Domaine (reference_values, domaine training_domain). |
| `description` | i18n_text |  |  |  |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Unicité : `UNIQUE (organization_id, id)`
- Index : `CREATE UNIQUE INDEX competencies_uq ON competencies (COALESCE(organization_id, '00000000-0000-0000-0000-000000000000'::uuid), code)`
- Politiques RLS : `tenant_read`, `tenant_write`

</details>

### employee_competencies

*Table 🔒* — Compétences évaluées des agents (historique conservé : une ligne par évaluation).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `competency_id` | uuid | FK → `competencies` | oui |  |  |
| `level` | smallint |  | oui |  | Niveau de maîtrise de 1 (notions) à 5 (expert) - échelle à confirmer. |
| `source` | varchar(20) |  | oui |  |  |
| `assessed_at` | date |  | oui | CURRENT_DATE |  |
| `assessed_by` | uuid | FK → `users` |  |  |  |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((level >= 1) AND (level <= 5)))`
- Contrôle : `CHECK (source IN ('self', 'supervisor', 'training', 'certification', 'evaluation'))`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### training_programs

*Table 🔒* — Catalogue des programmes de formation.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `code` | varchar(30) |  | oui |  | Code court unique (dans l'institution). |
| `title` | i18n_text |  | oui |  | Intitulé bilingue {fr, en}. |
| `description` | i18n_text |  |  |  |  |
| `domain_code` | varchar(50) |  |  |  |  |
| `duration_hours` | numeric(6,1) |  |  |  |  |
| `is_certifying` | boolean |  | oui | false |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((duration_hours > (0)))`
- Unicité : `UNIQUE (organization_id, code)`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### training_program_competencies

*Table 🔒* — Compétences développées par un programme (N-N).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `training_program_id` | uuid | PK FK → `training_programs` | oui |  |  |
| `competency_id` | uuid | PK FK → `competencies` | oui |  |  |
| `target_level` | smallint |  |  |  |  |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((target_level >= 1) AND (target_level <= 5)))`
- Politiques RLS : `tpc_isolation`

</details>

### training_sessions

*Table 🔒* — Sessions planifiées d'un programme (formateurs, lieu, langue, coût, bailleur).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `training_program_id` | uuid | FK → `training_programs` | oui |  |  |
| `code` | varchar(30) |  | oui |  | Code court unique (dans l'institution). |
| `start_date` | date |  | oui |  | Date de début. |
| `end_date` | date |  | oui |  | Date de fin (NULL = en cours). |
| `location` | varchar(200) |  |  |  |  |
| `site_id` | uuid | FK → `sites` |  |  |  |
| `delivery_mode` | varchar(20) |  | oui | 'onsite' |  |
| `provider_name` | varchar(200) |  |  |  |  |
| `trainer_names` | text |  |  |  | Formateurs externes. |
| `trainer_employee_id` | uuid | FK → `employees` |  |  | Formateur interne. |
| `capacity` | smallint |  |  |  |  |
| `language` | locale_code | FK → `languages` |  |  | Langue de la formation. |
| `cost_amount` | money_amount |  |  |  |  |
| `cost_currency` | currency_code | FK → `currencies` |  |  |  |
| `funding_source` | varchar(150) |  |  |  | Financement (budget propre, partenaire...). |
| `status` | varchar(20) |  | oui | 'planned' | Statut (valeurs contrôlées, traduites par l'interface). |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((capacity > 0))`
- Contrôle : `CHECK ((end_date >= start_date))`
- Contrôle : `CHECK (delivery_mode IN ('onsite', 'online', 'hybrid'))`
- Contrôle : `CHECK (status IN ('planned', 'open', 'in_progress', 'completed', 'cancelled'))`
- Unicité : `UNIQUE (organization_id, code)`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### employee_trainings

*Table 🔒* — Participation des agents aux formations internes, ou formations externes déclarées (historique de formation).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `training_session_id` | uuid | FK → `training_sessions` |  |  |  |
| `external_title` | varchar(255) |  |  |  | Intitulé si formation suivie hors catalogue. |
| `external_provider` | varchar(200) |  |  |  |  |
| `start_date` | date |  |  |  | Date de début. |
| `end_date` | date |  |  |  | Date de fin (NULL = en cours). |
| `status` | varchar(20) |  | oui | 'registered' | Statut (valeurs contrôlées, traduites par l'interface). |
| `score` | numeric(6,2) |  |  |  |  |
| `evaluation_rating` | smallint |  |  |  | Évaluation de la formation par le participant. |
| `evaluation_comment` | text |  |  |  |  |
| `certificate_document_id` | uuid | FK → `documents` |  |  | Attestation ou certificat obtenu. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((training_session_id IS NOT NULL) OR (external_title IS NOT NULL)))`
- Contrôle : `CHECK (((evaluation_rating >= 1) AND (evaluation_rating <= 5)))`
- Contrôle : `CHECK (status IN ('nominated', 'registered', 'attended', 'completed', 'failed', 'absent', 'cancelled'))`
- Unicité : `UNIQUE (organization_id, id)`
- Index : `CREATE UNIQUE INDEX employee_trainings_session_uq ON employee_trainings (training_session_id, employee_id) WHERE (training_session_id IS NOT NULL)`
- Politiques RLS : `tenant_isolation`

</details>

### employee_certifications

*Table 🔒* — Diplômes professionnels, certifications et attestations avec dates d'expiration (alertes de renouvellement).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `name` | varchar(255) |  | oui |  | Libellé bilingue {fr, en}. |
| `issuer` | varchar(200) |  |  |  |  |
| `certificate_number` | varchar(100) |  |  |  |  |
| `issued_on` | date |  |  |  |  |
| `expires_on` | date |  |  |  |  |
| `document_id` | uuid | FK → `documents` |  |  |  |
| `employee_training_id` | uuid | FK → `employee_trainings` |  |  |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((expires_on IS NULL) OR (issued_on IS NULL) OR (expires_on >= issued_on)))`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### training_needs

*Table 🔒* — Besoins en formation identifiés (individuels ou par unité).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` |  |  | Dossier agent concerné. |
| `department_id` | uuid | FK → `departments` |  |  |  |
| `competency_id` | uuid | FK → `competencies` |  |  |  |
| `description` | text |  | oui |  |  |
| `priority` | varchar(10) |  | oui | 'medium' |  |
| `source` | varchar(20) |  | oui |  |  |
| `status` | varchar(20) |  | oui | 'identified' | Statut (valeurs contrôlées, traduites par l'interface). |
| `created_at` | timestamptz |  | oui | now() | Date de création. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((employee_id IS NOT NULL) OR (department_id IS NOT NULL)))`
- Contrôle : `CHECK (priority IN ('low', 'medium', 'high', 'critical'))`
- Contrôle : `CHECK (source IN ('evaluation', 'supervisor', 'self', 'strategic_plan'))`
- Contrôle : `CHECK (status IN ('identified', 'planned', 'addressed', 'dismissed'))`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

## Évaluations, missions, discipline et distinctions, départs et retraites

### performance_cycles

*Table 🔒* — Campagnes d'évaluation périodiques.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `code` | varchar(30) |  | oui |  | Code court unique (dans l'institution). |
| `name` | i18n_text |  | oui |  | Libellé bilingue {fr, en}. |
| `period_start` | date |  | oui |  |  |
| `period_end` | date |  | oui |  |  |
| `status` | varchar(20) |  | oui | 'planned' | Statut (valeurs contrôlées, traduites par l'interface). |
| `rating_scale` | jsonb |  | oui | '{}' | Échelle de notation de la campagne (bornes, mentions bilingues). |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((period_end >= period_start))`
- Contrôle : `CHECK (status IN ('planned', 'objectives_setting', 'in_progress', 'review', 'closed'))`
- Unicité : `UNIQUE (organization_id, code)`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### performance_criteria

*Table 🔒* — Indicateurs d'évaluation : ponctualité, productivité, discipline, compétences, collaboration, performance...

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `code` | varchar(30) |  | oui |  | Code court unique (dans l'institution). |
| `name` | i18n_text |  | oui |  | Libellé bilingue {fr, en}. |
| `description` | i18n_text |  |  |  |  |
| `default_weight` | numeric(5,2) |  |  |  |  |
| `is_active` | boolean |  | oui | true |  |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((default_weight >= (0)))`
- Unicité : `UNIQUE (organization_id, code)`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### performance_objectives

*Table 🔒* — Objectifs individuels (employee_id) ou collectifs (department_id) d'une campagne.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `performance_cycle_id` | uuid | FK → `performance_cycles` | oui |  |  |
| `employee_id` | uuid | FK → `employees` |  |  | Dossier agent concerné. |
| `department_id` | uuid | FK → `departments` |  |  |  |
| `title` | varchar(255) |  | oui |  | Intitulé bilingue {fr, en}. |
| `description` | text |  |  |  |  |
| `indicator` | varchar(255) |  |  |  |  |
| `target_value` | varchar(100) |  |  |  |  |
| `achieved_value` | varchar(100) |  |  |  |  |
| `weight` | numeric(5,2) |  |  |  |  |
| `achievement_rate` | numeric(5,2) |  |  |  |  |
| `status` | varchar(20) |  | oui | 'draft' | Statut (valeurs contrôlées, traduites par l'interface). |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((achievement_rate >= (0)))`
- Contrôle : `CHECK (((employee_id IS NULL) <> (department_id IS NULL)))`
- Contrôle : `CHECK (status IN ('draft', 'agreed', 'in_progress', 'achieved', 'partially_achieved', 'not_achieved', 'cancelled'))`
- Contrôle : `CHECK ((weight >= (0)))`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### performance_reviews

*Table 🔒* — Évaluations : autoévaluation, évaluation par le supérieur, harmonisation. L'agent prend connaissance et peut commenter ou contester.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `performance_cycle_id` | uuid | FK → `performance_cycles` | oui |  |  |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `reviewer_employee_id` | uuid | FK → `employees` |  |  | Évaluateur (supérieur hiérarchique). |
| `review_type` | varchar(20) |  | oui |  |  |
| `overall_score` | numeric(6,2) |  |  |  |  |
| `overall_rating_code` | varchar(30) |  |  |  | Mention selon l'échelle de la campagne. |
| `strengths` | text |  |  |  |  |
| `improvement_areas` | text |  |  |  |  |
| `comments` | text |  |  |  |  |
| `employee_comment` | text |  |  |  | Observations de l'agent évalué. |
| `status` | varchar(20) |  | oui | 'draft' | Statut (valeurs contrôlées, traduites par l'interface). |
| `submitted_at` | timestamptz |  |  |  |  |
| `acknowledged_at` | timestamptz |  |  |  |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((((review_type) <> 'self') OR (reviewer_employee_id IS NULL) OR (reviewer_employee_id = employee_id)))`
- Contrôle : `CHECK (review_type IN ('self', 'supervisor', 'calibration'))`
- Contrôle : `CHECK (status IN ('draft', 'submitted', 'acknowledged', 'contested', 'final'))`
- Unicité : `UNIQUE (organization_id, id)`
- Unicité : `UNIQUE (performance_cycle_id, employee_id, review_type)`
- Politiques RLS : `tenant_isolation`

</details>

### performance_review_scores

*Table 🔒* — Notes détaillées d'une évaluation, par critère, objectif ou compétence.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `performance_review_id` | uuid | FK → `performance_reviews` | oui |  |  |
| `performance_criterion_id` | uuid | FK → `performance_criteria` |  |  |  |
| `performance_objective_id` | uuid | FK → `performance_objectives` |  |  |  |
| `competency_id` | uuid | FK → `competencies` |  |  |  |
| `score` | numeric(6,2) |  | oui |  |  |
| `weight` | numeric(5,2) |  |  |  |  |
| `comment` | text |  |  |  |  |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((num_nonnulls(performance_criterion_id, performance_objective_id, competency_id) = 1))`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### missions

*Table 🔒* — Ordres de mission (ex. mission INSP en province pour la surveillance épidémiologique) ; déploiements d'urgence COUSP.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `reference_number` | varchar(50) |  | oui |  | Numéro de l'ordre de mission. |
| `purpose` | text |  | oui |  |  |
| `mission_type` | varchar(20) |  | oui | 'domestic' |  |
| `destination_province_id` | uuid | FK → `provinces` |  |  |  |
| `destination_text` | varchar(255) |  | oui |  | Lieu(x) de mission. |
| `departure_date` | date |  | oui |  |  |
| `return_date` | date |  | oui |  |  |
| `transport_mode` | varchar(30) |  |  |  |  |
| `funding_source` | varchar(150) |  |  |  | Bailleur / budget finançant la mission. |
| `budget_line` | varchar(60) |  |  |  |  |
| `requesting_department_id` | uuid | FK → `departments` |  |  |  |
| `status` | varchar(20) |  | oui | 'draft' | Statut (valeurs contrôlées, traduites par l'interface). |
| `order_document_id` | uuid | FK → `documents` |  |  | Ordre de mission généré (FR/EN). |
| `requested_by` | uuid | FK → `users` |  |  |  |
| `approved_by` | uuid | FK → `users` |  |  | Utilisateur ayant validé. |
| `approved_at` | timestamptz |  |  |  | Date de validation. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((return_date >= departure_date))`
- Contrôle : `CHECK ((((status) <> ALL ((ARRAY['approved', 'in_progress', 'completed', 'closed']))) OR (approved_by IS NOT NULL)))`
- Contrôle : `CHECK (mission_type IN ('domestic', 'international', 'emergency_deployment'))`
- Contrôle : `CHECK (status IN ('draft', 'submitted', 'approved', 'rejected', 'in_progress', 'completed', 'closed', 'cancelled'))`
- Unicité : `UNIQUE (organization_id, id)`
- Unicité : `UNIQUE (organization_id, reference_number)`
- Politiques RLS : `tenant_isolation`

</details>

### mission_participants

*Table 🔒* — Agents désignés pour une mission, frais de séjour et avances. Les taux de frais de mission sont paramétrés par l'institution.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `mission_id` | uuid | FK → `missions` | oui |  |  |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `role` | varchar(60) |  |  |  |  |
| `daily_allowance` | money_amount |  |  |  | Indemnité journalière appliquée. |
| `allowance_days` | numeric(5,1) |  |  |  |  |
| `currency` | currency_code | FK → `currencies` |  |  |  |
| `advance_amount` | money_amount |  |  |  | Avance versée avant départ. |
| `advance_paid_at` | timestamptz |  |  |  |  |
| `settlement_status` | varchar(20) |  | oui | 'pending' | État de la justification des dépenses. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (settlement_status IN ('pending', 'justified', 'settled', 'refund_due'))`
- Unicité : `UNIQUE (mission_id, employee_id)`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### mission_expenses

*Table 🔒* — Justification des dépenses de mission (pièces jointes).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `mission_participant_id` | uuid | FK → `mission_participants` | oui |  |  |
| `expense_category` | varchar(30) |  | oui |  |  |
| `expense_date` | date |  |  |  |  |
| `amount` | money_amount |  | oui |  |  |
| `currency` | currency_code | FK → `currencies` | oui |  |  |
| `description` | text |  |  |  |  |
| `receipt_document_id` | uuid | FK → `documents` |  |  |  |
| `status` | varchar(20) |  | oui | 'submitted' | Statut (valeurs contrôlées, traduites par l'interface). |
| `reviewed_by` | uuid | FK → `users` |  |  |  |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((amount) > (0)))`
- Contrôle : `CHECK (expense_category IN ('transport', 'accommodation', 'meals', 'per_diem', 'communication', 'other'))`
- Contrôle : `CHECK (status IN ('submitted', 'accepted', 'rejected'))`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### mission_reports

*Table 🔒* — Rapports de mission.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `mission_id` | uuid | FK → `missions` | oui |  |  |
| `submitted_by_employee_id` | uuid | FK → `employees` | oui |  |  |
| `summary` | text |  | oui |  |  |
| `document_id` | uuid | FK → `documents` |  |  |  |
| `submitted_at` | timestamptz |  | oui | now() |  |
| `accepted_by` | uuid | FK → `users` |  |  |  |
| `accepted_at` | timestamptz |  |  |  |  |

<details><summary>Contraintes, index et déclencheurs</summary>

- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### disciplinary_cases

*Table 🔒* — Dossiers disciplinaires (avertissements, observations, procédures). ACCÈS STRICTEMENT CONTRÔLÉ : permission sensible discipline.* et consultation journalisée.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `case_number` | varchar(50) |  | oui |  |  |
| `case_type` | varchar(20) |  | oui |  |  |
| `facts` | text |  | oui |  | Exposé des faits reprochés. |
| `facts_date` | date |  |  |  |  |
| `opened_at` | date |  | oui | CURRENT_DATE |  |
| `reported_by` | uuid | FK → `users` |  |  |  |
| `status` | varchar(20) |  | oui | 'open' | Statut (valeurs contrôlées, traduites par l'interface). |
| `hearing_date` | date |  |  |  |  |
| `employee_defense` | text |  |  |  | Explications / moyens de défense de l'agent (droits de la défense). |
| `closed_at` | date |  |  |  |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (case_type IN ('warning', 'observation', 'procedure'))`
- Contrôle : `CHECK (status IN ('open', 'hearing', 'deliberation', 'decided', 'appealed', 'closed', 'dismissed'))`
- Unicité : `UNIQUE (organization_id, case_number)`
- Unicité : `UNIQUE (organization_id, id)`
- Déclencheurs : `disciplinary_cases_audit`
- Politiques RLS : `tenant_isolation`

</details>

### disciplinary_decisions

*Table 🔒* — Décisions et sanctions prononcées (types de sanction autorisés paramétrés dans reference_values, domaine sanction_type).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `disciplinary_case_id` | uuid | FK → `disciplinary_cases` | oui |  |  |
| `sanction_type_id` | uuid | FK → `reference_values` | oui |  |  |
| `decision_reference` | varchar(100) |  | oui |  |  |
| `decision_date` | date |  | oui |  |  |
| `authority` | varchar(150) |  | oui |  |  |
| `effective_from` | date |  |  |  |  |
| `effective_to` | date |  |  |  |  |
| `payroll_impact` | boolean |  | oui | false | La sanction a un effet sur la paie (ex. retenue), traité par une régularisation. |
| `decision_document_id` | uuid | FK → `documents` |  |  |  |
| `created_by` | uuid | FK → `users` |  |  | Utilisateur auteur de la création. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((effective_to IS NULL) OR (effective_from IS NULL) OR (effective_to >= effective_from)))`
- Unicité : `UNIQUE (organization_id, id)`
- Déclencheurs : `disciplinary_decisions_audit`
- Politiques RLS : `tenant_isolation`

</details>

### awards

*Table 🔒* — Distinctions, félicitations et récompenses.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `award_type_id` | uuid | FK → `reference_values` | oui |  |  |
| `award_date` | date |  | oui |  |  |
| `reason` | text |  |  |  |  |
| `authority` | varchar(150) |  |  |  |  |
| `decision_document_id` | uuid | FK → `documents` |  |  |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### employee_exits

*Table 🔒* — Départs : démission, fin de contrat, licenciement, retraite, décès, transfert définitif. Le dossier reste consultable après clôture (RG009 v1).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid | FK → `employees` | oui |  | Dossier agent concerné. |
| `exit_type` | varchar(30) |  | oui |  |  |
| `notice_date` | date |  |  |  |  |
| `effective_date` | date |  | oui |  |  |
| `reason` | text |  |  |  |  |
| `decision_reference` | varchar(100) |  |  |  |  |
| `decision_document_id` | uuid | FK → `documents` |  |  |  |
| `final_settlement_run_item_id` | uuid | FK → `payroll_run_items` |  |  | Décompte final calculé par la paie (run_type final_settlement). |
| `certificate_document_id` | uuid | FK → `documents` |  |  | Certificat de travail / documents de sortie générés. |
| `status` | varchar(20) |  | oui | 'initiated' | Statut (valeurs contrôlées, traduites par l'interface). |
| `validated_by` | uuid | FK → `users` |  |  |  |
| `validated_at` | timestamptz |  |  |  |  |
| `archived_at` | timestamptz |  |  |  | Archivage du dossier (lecture seule). |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (status IN ('initiated', 'cancelled')) OR (validated_by IS NOT NULL)))`
- Contrôle : `CHECK (exit_type IN ('resignation', 'end_of_contract', 'dismissal', 'retirement', 'death', 'permanent_transfer', 'other'))`
- Contrôle : `CHECK (status IN ('initiated', 'validated', 'settled', 'archived', 'cancelled'))`
- Unicité : `UNIQUE (organization_id, id)`
- Index : `CREATE UNIQUE INDEX employee_exits_one_active ON employee_exits (employee_id) WHERE ((status)::text <> 'cancelled'::text)`
- Déclencheurs : `employee_exits_audit`
- Politiques RLS : `tenant_isolation`

</details>

### retirement_records

*Table 🔒* — Informations propres aux mises à la retraite (dossier de pension, calcul des droits selon les règles validées).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_exit_id` | uuid | FK → `employee_exits` | oui |  |  |
| `retirement_basis` | varchar(20) |  | oui |  |  |
| `pension_file_reference` | varchar(100) |  |  |  |  |
| `pension_body` | varchar(150) |  |  |  |  |
| `service_years` | numeric(5,2) |  |  |  |  |
| `rights_computation` | jsonb |  |  |  | Détail du calcul des droits (règles à valider, voir décisions ouvertes). |
| `notes` | text |  |  |  |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (retirement_basis IN ('age', 'length_of_service', 'invalidity', 'early', 'other'))`
- Unicité : `UNIQUE (employee_exit_id)`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

## Notifications, modèles de documents bilingues, audit, exports, intégrations

### notification_templates

*Table 🔒* — Modèles de notifications par événement, canal et langue (une ligne FR et une ligne EN). NULL = modèle national surchargeable.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` |  |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `code` | varchar(80) |  | oui |  | Événement déclencheur, ex. leave_request.approved, contract.expiring, payslip.published. |
| `channel` | varchar(10) |  | oui |  |  |
| `language` | locale_code | FK → `languages` | oui |  |  |
| `subject` | varchar(255) |  |  |  |  |
| `body` | text |  | oui |  | Gabarit avec variables, ex. {{employee_name}}. |
| `is_active` | boolean |  | oui | true |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (channel IN ('in_app', 'email', 'sms'))`
- Unicité : `UNIQUE (organization_id, id)`
- Index : `CREATE UNIQUE INDEX notification_templates_uq ON notification_templates (COALESCE(organization_id, '00000000-0000-0000-0000-000000000000'::uuid), code, channel, language)`
- Politiques RLS : `tenant_read`, `tenant_write`

</details>

### notifications

*Table 🔒* — Notifications envoyées aux utilisateurs, rendues dans la langue du destinataire.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `user_id` | uuid | FK → `users` | oui |  |  |
| `template_code` | varchar(80) |  | oui |  |  |
| `channel` | varchar(10) |  | oui |  |  |
| `language` | locale_code | FK → `languages` | oui |  | Langue de rendu = langue préférée de l'utilisateur. |
| `data` | jsonb |  | oui | '{}' | Variables de rendu. |
| `rendered_subject` | varchar(255) |  |  |  |  |
| `rendered_body` | text |  |  |  |  |
| `subject_type` | varchar(60) |  |  |  | Objet concerné (lien profond dans l'interface). |
| `subject_id` | uuid |  |  |  |  |
| `status` | varchar(20) |  | oui | 'pending' | Statut (valeurs contrôlées, traduites par l'interface). |
| `sent_at` | timestamptz |  |  |  |  |
| `read_at` | timestamptz |  |  |  |  |
| `error` | text |  |  |  |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (channel IN ('in_app', 'email', 'sms'))`
- Contrôle : `CHECK (status IN ('pending', 'sent', 'delivered', 'failed', 'read'))`
- Unicité : `UNIQUE (organization_id, id)`
- Index : `CREATE INDEX notifications_user_idx ON notifications (user_id, created_at DESC) WHERE (read_at IS NULL)`
- Politiques RLS : `tenant_isolation`

</details>

### document_templates

*Table 🔒* — Modèles des documents générés en FR et EN : bulletin de paie, ordre de mission, décision de congé, fiche d'engagement, attestation, certificat de travail.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` |  |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `code` | varchar(80) |  | oui |  | Type de document, ex. payslip, mission_order, leave_decision, employment_certificate. |
| `language` | locale_code | FK → `languages` | oui |  |  |
| `version` | integer |  | oui | 1 |  |
| `name` | varchar(150) |  | oui |  | Libellé bilingue {fr, en}. |
| `output_format` | varchar(10) |  | oui | 'pdf' |  |
| `template_body` | text |  | oui |  | Gabarit (Blade/HTML) avec variables. |
| `is_active` | boolean |  | oui | true |  |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `updated_at` | timestamptz |  | oui | now() | Date de dernière modification. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (output_format IN ('pdf', 'docx', 'xlsx'))`
- Unicité : `UNIQUE (organization_id, id)`
- Index : `CREATE UNIQUE INDEX document_templates_uq ON document_templates (COALESCE(organization_id, '00000000-0000-0000-0000-000000000000'::uuid), code, language, version)`
- Politiques RLS : `tenant_read`, `tenant_write`

</details>

### audit_logs

*Table 🔒* — Journal d'audit en ajout seul : modifications (trigger base de données), consultations et exports de données sensibles (application), accès inter-institutions. À partitionner par mois en production.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | bigint | PK | oui |  | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` |  |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `user_id` | uuid |  |  |  |  |
| `action` | varchar(20) |  | oui |  | Type d'opération. security = événement de sécurité du compte (détail dans new_values.event). |
| `entity_type` | varchar(60) |  | oui |  | Table ou objet concerné. |
| `entity_id` | text |  |  |  |  |
| `old_values` | jsonb |  |  |  | Valeurs avant modification. |
| `new_values` | jsonb |  |  |  | Valeurs après modification. |
| `is_sensitive` | boolean |  | oui | false | Opération sur données sensibles (paie, discipline, données personnelles). |
| `justification` | text |  |  |  | Motif déclaré (obligatoire pour cross_org_access). |
| `ip_address` | inet |  |  |  |  |
| `user_agent` | text |  |  |  |  |
| `request_id` | varchar(64) |  |  |  | Identifiant de la requête HTTP (corrélation avec les logs). |
| `source` | varchar(10) |  | oui | 'app' | db = trigger PostgreSQL, app = Laravel, edge = serveur local. |
| `occurred_at` | timestamptz |  | oui | now() |  |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (action IN ('create', 'update', 'delete', 'view', 'export', 'approve', 'reject', 'login', 'logout', 'permission_change', 'cross_org_access', 'sync', 'security'))`
- Contrôle : `CHECK (source IN ('app', 'db', 'edge', 'api'))`
- Index : `CREATE INDEX audit_logs_entity_idx ON audit_logs (entity_type, entity_id, occurred_at DESC)`
- Index : `CREATE INDEX audit_logs_org_idx ON audit_logs (organization_id, occurred_at DESC)`
- Index : `CREATE INDEX audit_logs_user_idx ON audit_logs (user_id, occurred_at DESC)`
- Déclencheurs : `audit_logs_append_only`
- Politiques RLS : `audit_insert`, `audit_read`

</details>

### data_exports

*Table 🔒* — Registre des exports de données (contrôle des exports, §8.11). Un export de données sensibles exige une justification.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` | oui |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `user_id` | uuid | FK → `users` | oui |  |  |
| `export_type` | varchar(60) |  | oui |  | Rapport ou jeu de données exporté (états de paie, liste du personnel...). |
| `format` | varchar(10) |  | oui |  |  |
| `filters` | jsonb |  | oui | '{}' |  |
| `row_count` | integer |  |  |  |  |
| `contains_sensitive` | boolean |  | oui | false |  |
| `justification` | text |  |  |  |  |
| `document_id` | uuid | FK → `documents` |  |  |  |
| `approved_by` | uuid | FK → `users` |  |  | Utilisateur ayant validé. |
| `created_at` | timestamptz |  | oui | now() | Date de création. |
| `expires_at` | timestamptz |  |  |  | Date de purge du fichier généré. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (((NOT contains_sensitive) OR (COALESCE(justification, '') <> '')))`
- Contrôle : `CHECK (format IN ('pdf', 'xlsx', 'csv', 'json'))`
- Unicité : `UNIQUE (organization_id, id)`
- Politiques RLS : `tenant_isolation`

</details>

### integration_logs

*Table 🔒* — Journal des échanges avec les systèmes externes (pointeuses, banques, opérateurs mobile money, SMS, email, systèmes financiers).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | bigint | PK | oui |  | Identifiant technique (UUID). |
| `organization_id` | uuid | FK → `organizations` |  |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `integration` | varchar(40) |  | oui |  | Système, ex. hikvision, bank_x, sms_gateway. |
| `direction` | varchar(10) |  | oui |  |  |
| `operation` | varchar(100) |  | oui |  |  |
| `idempotency_key` | varchar(100) |  |  |  | Clé d'idempotence de l'opération (une seule réussite par clé). |
| `status` | varchar(20) |  | oui |  | Statut (valeurs contrôlées, traduites par l'interface). |
| `http_status` | smallint |  |  |  |  |
| `request_summary` | jsonb |  |  |  |  |
| `response_summary` | jsonb |  |  |  |  |
| `error` | text |  |  |  |  |
| `duration_ms` | integer |  |  |  |  |
| `occurred_at` | timestamptz |  | oui | now() |  |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK (direction IN ('inbound', 'outbound'))`
- Contrôle : `CHECK (status IN ('success', 'failure', 'retrying'))`
- Index : `CREATE INDEX integration_logs_idx ON integration_logs (organization_id, integration, occurred_at DESC)`
- Index : `CREATE UNIQUE INDEX integration_logs_idem_uq ON integration_logs (integration, idempotency_key) WHERE ((idempotency_key IS NOT NULL) AND ((status)::text = 'success'::text))`
- Politiques RLS : `integration_rw`

</details>

## Vues de lecture (reporting M17, portail, contrôles).

### v_current_assignments

*Vue* — Affectation principale en cours de chaque agent (l'historique reste dans employee_assignments).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid |  |  |  | Identifiant technique (UUID). |
| `organization_id` | uuid |  |  |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid |  |  |  | Dossier agent concerné. |
| `department_id` | uuid |  |  |  |  |
| `position_id` | uuid |  |  |  |  |
| `site_id` | uuid |  |  |  |  |
| `supervisor_employee_id` | uuid |  |  |  |  |
| `function_title` | i18n_text |  |  |  |  |
| `is_primary` | boolean |  |  |  |  |
| `is_interim` | boolean |  |  |  |  |
| `start_date` | date |  |  |  | Date de début. |
| `end_date` | date |  |  |  | Date de fin (NULL = en cours). |
| `career_event_id` | uuid |  |  |  |  |
| `status` | varchar(20) |  |  |  | Statut (valeurs contrôlées, traduites par l'interface). |
| `created_by` | uuid |  |  |  | Utilisateur auteur de la création. |
| `created_at` | timestamptz |  |  |  | Date de création. |
| `updated_at` | timestamptz |  |  |  | Date de dernière modification. |

### v_employee_directory

*Vue* — Annuaire consolidé : identité, affectation, grade et contrat en cours (base des listes et tableaux de bord d'effectifs).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `organization_id` | uuid |  |  |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid |  |  |  | Dossier agent concerné. |
| `employee_number` | varchar(50) |  |  |  |  |
| `administrative_number` | varchar(50) |  |  |  |  |
| `last_name` | varchar(100) |  |  |  |  |
| `middle_name` | varchar(100) |  |  |  |  |
| `first_name` | varchar(100) |  |  |  |  |
| `sex` | char(1) |  |  |  |  |
| `birth_date` | date |  |  |  |  |
| `hire_date` | date |  |  |  |  |
| `lifecycle_status` | varchar(20) |  |  |  |  |
| `department_id` | uuid |  |  |  |  |
| `department_name_fr` | text |  |  |  |  |
| `department_name_en` | text |  |  |  |  |
| `position_id` | uuid |  |  |  |  |
| `position_title_fr` | text |  |  |  |  |
| `position_title_en` | text |  |  |  |  |
| `site_id` | uuid |  |  |  |  |
| `province_id` | uuid |  |  |  |  |
| `supervisor_employee_id` | uuid |  |  |  |  |
| `job_grade_id` | uuid |  |  |  |  |
| `grade_step` | smallint |  |  |  |  |
| `job_category_id` | uuid |  |  |  |  |
| `contract_type_id` | uuid |  |  |  |  |

### v_workforce_stats

*Vue* — Effectifs par direction, province, catégorie, statut, sexe (indicateurs M17).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `organization_id` | uuid |  |  |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `department_id` | uuid |  |  |  |  |
| `province_id` | uuid |  |  |  |  |
| `job_category_id` | uuid |  |  |  |  |
| `contract_type_id` | uuid |  |  |  |  |
| `sex` | char(1) |  |  |  |  |
| `lifecycle_status` | varchar(20) |  |  |  |  |
| `headcount` | bigint |  |  |  |  |

### v_position_occupancy

*Vue* — Postes budgétisés, occupés et vacants (planification des effectifs).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `organization_id` | uuid |  |  |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `position_id` | uuid |  |  |  |  |
| `code` | varchar(30) |  |  |  | Code court unique (dans l'institution). |
| `title` | i18n_text |  |  |  | Intitulé bilingue {fr, en}. |
| `department_id` | uuid |  |  |  |  |
| `budgeted_headcount` | smallint |  |  |  |  |
| `occupied` | bigint |  |  |  |  |
| `vacancies` | bigint |  |  |  |  |

### v_retirement_forecast

*Vue* — Départs à la retraite prévisionnels : premier terme atteint entre l'âge limite (retirement.age_limit) et la durée de carrière maximale depuis l'engagement (retirement.max_service_years), loi 16/013 art. 80 ; vide tant qu'aucun des deux paramètres n'est saisi.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `organization_id` | uuid |  |  |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid |  |  |  | Dossier agent concerné. |
| `employee_number` | varchar(50) |  |  |  |  |
| `last_name` | varchar(100) |  |  |  |  |
| `first_name` | varchar(100) |  |  |  |  |
| `birth_date` | date |  |  |  |  |
| `retirement_age_limit` | integer |  |  |  |  |
| `projected_retirement_date` | date |  |  |  |  |
| `hire_date` | date |  |  |  |  |
| `max_service_years` | integer |  |  |  |  |
| `retirement_basis` | text |  |  |  |  |

### v_attendance_monthly

*Vue* — Synthèse mensuelle de présence par agent : taux d'absentéisme et de ponctualité.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `organization_id` | uuid |  |  |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid |  |  |  | Dossier agent concerné. |
| `month` | date |  |  |  |  |
| `days_present` | bigint |  |  |  |  |
| `days_late` | bigint |  |  |  |  |
| `days_absent` | bigint |  |  |  |  |
| `days_expected` | bigint |  |  |  |  |
| `late_minutes` | bigint |  |  |  |  |
| `overtime_minutes` | bigint |  |  |  |  |
| `absenteeism_rate` | numeric |  |  |  |  |
| `punctuality_rate` | numeric |  |  |  |  |

### v_edge_sync_status

*Vue* — État de synchronisation des serveurs Edge (retard, événements non traités) - RG016.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `organization_id` | uuid |  |  |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `edge_node_id` | uuid |  |  |  |  |
| `code` | varchar(30) |  |  |  | Code court unique (dans l'institution). |
| `site_id` | uuid |  |  |  |  |
| `status` | varchar(20) |  |  |  | Statut (valeurs contrôlées, traduites par l'interface). |
| `last_seen_at` | timestamptz |  |  |  |  |
| `last_synced_until` | timestamptz |  |  |  |  |
| `sync_lag` | interval |  |  |  |  |
| `events_to_process` | bigint |  |  |  |  |

### v_payroll_period_readiness

*Vue* — Contrôles préalables à la clôture d'une paie : synchronisation Edge, corrections et heures supplémentaires en attente.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `organization_id` | uuid |  |  |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `payroll_period_id` | uuid |  |  |  |  |
| `code` | varchar(20) |  |  |  | Code court unique (dans l'institution). |
| `status` | varchar(20) |  |  |  | Statut (valeurs contrôlées, traduites par l'interface). |
| `unsynced_edge_nodes` | bigint |  |  |  |  |
| `pending_attendance_adjustments` | bigint |  |  |  |  |
| `pending_overtime` | bigint |  |  |  |  |

### v_missing_required_documents

*Vue* — Pièces obligatoires manquantes ou expirées par agent (alertes M16).

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `organization_id` | uuid |  |  |  | Institution propriétaire de la ligne (isolation multi-organisations, RLS). |
| `employee_id` | uuid |  |  |  | Dossier agent concerné. |
| `document_type_id` | uuid |  |  |  |  |
| `document_type_code` | varchar(50) |  |  |  |  |
| `name` | i18n_text |  |  |  | Libellé bilingue {fr, en}. |

## Authentification complète (fin du lot L01) : vérification en deux étapes

### user_action_tokens

*Table 🔒* — Liens à usage unique envoyés par e-mail : réinitialisation du mot de passe et invitation d'un nouveau compte. Le jeton en clair n'est jamais stocké.

| Colonne | Type | Clé | NN | Défaut | Description |
|---|---|---|---|---|---|
| `id` | uuid | PK | oui | uuid auto | Identifiant technique (UUID). |
| `user_id` | uuid | FK → `users` | oui |  |  |
| `purpose` | varchar(20) |  | oui |  | password_reset = mot de passe oublié ; invitation = premier mot de passe d'un compte créé par un administrateur. |
| `token_hash` | char(64) |  | oui |  | Empreinte SHA-256 du jeton envoyé. |
| `organization_id` | uuid | FK → `organizations` |  |  | Institution qui a invité le compte (invitation), pour la traçabilité. |
| `created_by` | uuid | FK → `users` |  |  | Administrateur à l'origine de l'invitation. |
| `expires_at` | timestamptz |  | oui |  | Fin de validité du lien. |
| `used_at` | timestamptz |  |  |  | Date d'utilisation (un lien ne sert qu'une fois). |
| `created_at` | timestamptz |  | oui | now() | Date de création. |

<details><summary>Contraintes, index et déclencheurs</summary>

- Contrôle : `CHECK ((expires_at > created_at))`
- Contrôle : `CHECK (purpose IN ('password_reset', 'invitation'))`
- Unicité : `UNIQUE (token_hash)`
- Index : `CREATE INDEX user_action_tokens_user_idx ON user_action_tokens (user_id, purpose) WHERE (used_at IS NULL)`
- Politiques RLS : `user_action_tokens_own`

</details>

