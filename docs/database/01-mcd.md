# Modèle conceptuel de données (MCD) SIGRH

Ce document décrit les entités, les associations et leurs cardinalités. Les noms d'entités
sont ceux des tables (anglais, conventions Laravel). Le détail de chaque attribut est dans le
[dictionnaire de données](02-dictionnaire-de-donnees.md), le modèle relationnel dans le
[MLD](03-mld.md) et la structure réelle dans [`database/schema/`](../../database/schema).

Lecture des cardinalités Mermaid : `||` exactement un, `o|` zéro ou un, `|{` un ou plusieurs,
`o{` zéro ou plusieurs.

## 1. Principes structurants

1. **Multi-organisations.** `organizations` est la racine. Toute entité métier appartient à une
   seule institution (`organization_id`). Les associations entre entités métier ne traversent
   jamais la frontière d'une institution (clés étrangères composites, voir §10).
2. **Personne ≠ dossier agent** (cahier des charges §3.4). `people` porte l'identité physique,
   partagée ; `employees` est la relation entre une personne et une institution. Une même
   personne peut avoir un dossier INSP et un dossier COUSP, chacun avec ses contrats, sa paie
   et ses droits.
3. **Historiser au lieu d'écraser.** Affectations, grades, statuts, contrats, rémunérations,
   règles de paie et soldes de congés sont des historiques datés. L'état « actuel » est une
   vue (`v_current_assignments`, `leave_balances`), jamais une colonne mise à jour.
4. **Brut et corrections séparés.** Un pointage brut est immuable, une paie clôturée aussi :
   les erreurs se corrigent par des lignes de correction (`attendance_adjustments`,
   `payroll_adjustments`) justifiées et validées par une autre personne.
5. **Rien d'officiel n'est codé en dur.** Grades, catégories, types de contrats, types de
   congés, droits, rubriques et règles de paie, âge de retraite, sanctions : tout est
   paramétré par institution (voir [décisions ouvertes](04-decisions-ouvertes.md)).
6. **Bilingue français / anglais.** Tout libellé de référence est un `i18n_text`
   (`{"fr": "…", "en": "…"}`). Chaque utilisateur a une langue (`users.locale`), chaque agent
   une langue de documents (`employees.preferred_locale`), et les modèles de notifications et
   de documents existent dans les deux langues.

## 2. Vue d'ensemble

```mermaid
erDiagram
    ORGANIZATIONS ||--o{ SITES : "dispose de"
    ORGANIZATIONS ||--o{ DEPARTMENTS : "organise"
    ORGANIZATIONS ||--o{ EMPLOYEES : "emploie"
    ORGANIZATIONS ||--o{ USER_ORGANIZATIONS : "habilite"
    PEOPLE ||--o{ EMPLOYEES : "a un dossier dans"
    DEPARTMENTS ||--o{ POSITIONS : "comprend"
    EMPLOYEES ||--o{ EMPLOYMENT_CONTRACTS : "signe"
    EMPLOYEES ||--o{ EMPLOYEE_ASSIGNMENTS : "reçoit"
    DEPARTMENTS ||--o{ EMPLOYEE_ASSIGNMENTS : "accueille"
    EMPLOYEES ||--o{ ATTENDANCE_EVENTS : "pointe"
    EMPLOYEES ||--o{ LEAVE_REQUESTS : "demande"
    EMPLOYEES ||--o{ PAYROLL_RUN_ITEMS : "est payé par"
    PAYROLL_PERIODS ||--o{ PAYROLL_RUNS : "contient"
    PAYROLL_RUNS ||--o{ PAYROLL_RUN_ITEMS : "produit"
    PAYROLL_RUN_ITEMS ||--o{ PAYSLIPS : "génère"
    EMPLOYEES ||--o{ EMPLOYEE_TRAININGS : "participe"
    EMPLOYEES ||--o{ MISSION_PARTICIPANTS : "part en"
    EMPLOYEES ||--o{ PERFORMANCE_REVIEWS : "est évalué"
    SITES ||--o{ EDGE_NODES : "héberge"
    EDGE_NODES ||--o{ ATTENDANCE_DEVICES : "collecte"
    USERS ||--o{ USER_ORGANIZATIONS : "est rattaché"
    USER_ORGANIZATIONS o|--o| EMPLOYEES : "portail agent"
```

## 3. Organisation, référentiels et sécurité

```mermaid
erDiagram
    ORGANIZATIONS o|--o{ ORGANIZATIONS : "tutelle de"
    ORGANIZATIONS ||--o{ ORGANIZATION_SETTINGS : "paramètre"
    PROVINCES ||--o{ SITES : "localise"
    ORGANIZATIONS ||--o{ SITES : "dispose de"
    ORGANIZATIONS ||--o{ ORG_UNIT_TYPES : "définit"
    ORG_UNIT_TYPES ||--o{ DEPARTMENTS : "type de"
    DEPARTMENTS o|--o{ DEPARTMENTS : "parent de"
    SITES o|--o{ DEPARTMENTS : "abrite"
    DEPARTMENTS ||--o{ POSITIONS : "comprend"
    JOB_CATEGORIES ||--o{ JOB_GRADES : "regroupe"
    JOB_GRADES o|--o{ POSITIONS : "requis pour"
    ORGANIZATIONS ||--o{ CONTRACT_TYPES : "définit"
    ORGANIZATIONS o|--o{ REFERENCE_VALUES : "paramètre"
    ORGANIZATIONS o|--o{ PUBLIC_HOLIDAYS : "calendrier"
    CURRENCIES ||--o{ CURRENCY_RATES : "cotée"

    USERS ||--o{ USER_ORGANIZATIONS : "est rattaché"
    ORGANIZATIONS ||--o{ USER_ORGANIZATIONS : "habilite"
    USERS ||--o{ USER_ROLE_ASSIGNMENTS : "reçoit"
    ROLES ||--o{ USER_ROLE_ASSIGNMENTS : "attribué via"
    ROLES ||--o{ ROLE_PERMISSIONS : "accorde"
    PERMISSIONS ||--o{ ROLE_PERMISSIONS : "incluse dans"
    USERS ||--o{ LOGIN_HISTORY : "se connecte"
    WORKFLOW_DEFINITIONS ||--|{ WORKFLOW_STEPS : "enchaîne"
    WORKFLOW_DEFINITIONS ||--o{ WORKFLOW_INSTANCES : "instancié en"
    WORKFLOW_INSTANCES ||--o{ WORKFLOW_ACTIONS : "trace"
    USERS ||--o{ WORKFLOW_ACTIONS : "décide"
```

| Association | Cardinalités | Règle |
|---|---|---|
| Institution — Site | 1,1 — 0,n | Un site appartient à une seule institution. |
| Unité — Unité parente | 0,1 — 0,n | Organigramme arborescent ; un déclencheur interdit les cycles. |
| Utilisateur — Institution | 0,n — 0,n | Via `user_organizations` ; définit les institutions accessibles (RLS). |
| Utilisateur — Rôle | 0,n — 0,n | Via `user_role_assignments`, avec périmètre (institution, site, unité, soi-même) et période. |
| Rôle — Permission | 0,n — 0,n | Permissions configurables, non figées dans le code (§10). |
| Circuit — Étapes | 1,1 — 1,n | Circuits de validation paramétrables par type d'objet. |
| Instance de circuit — Objet | 0,n — 1,1 | Relation polymorphe (`subject_type`, `subject_id`), une seule instance en cours par objet. |

## 4. Personnel, documents, contrats et carrières

```mermaid
erDiagram
    PEOPLE ||--o{ EMPLOYEES : "a un dossier dans"
    PEOPLE ||--o{ CANDIDATES : "postule comme"
    EMPLOYEES ||--o{ EMPLOYEE_CONTACTS : "joignable via"
    EMPLOYEES ||--o{ EMPLOYEE_STATUS_HISTORY : "historise"
    EMPLOYEES ||--o{ DOCUMENTS : "classe"
    DOCUMENT_TYPES ||--o{ DOCUMENTS : "type de"
    DOCUMENTS o|--o| DOCUMENTS : "remplace (version)"
    CONTRACT_TYPES ||--o{ EMPLOYMENT_CONTRACTS : "type de"
    EMPLOYEES ||--o{ EMPLOYMENT_CONTRACTS : "signe"
    EMPLOYMENT_CONTRACTS o|--o| EMPLOYMENT_CONTRACTS : "renouvelle"
    EMPLOYEES ||--o{ EMPLOYEE_ASSIGNMENTS : "reçoit"
    DEPARTMENTS ||--o{ EMPLOYEE_ASSIGNMENTS : "accueille"
    POSITIONS o|--o{ EMPLOYEE_ASSIGNMENTS : "occupé par"
    EMPLOYEES o|--o{ EMPLOYEE_ASSIGNMENTS : "supervise"
    EMPLOYEES ||--o{ EMPLOYEE_GRADES : "classé"
    JOB_GRADES ||--o{ EMPLOYEE_GRADES : "grade"
    EMPLOYEES ||--o{ CAREER_EVENTS : "connaît"
    CAREER_EVENTS o|--o{ EMPLOYEE_ASSIGNMENTS : "motive"
    CAREER_EVENTS o|--o{ EMPLOYEE_GRADES : "motive"
    TEAMS ||--o{ TEAM_MEMBERS : "compose"
    EMPLOYEES ||--o{ TEAM_MEMBERS : "membre de"
```

| Association | Cardinalités | Règle |
|---|---|---|
| Personne — Dossier agent | 1,1 — 0,n | Au plus un dossier par personne et par institution. |
| Dossier — Contrat | 1,1 — 0,n | Contrats successifs ; jamais deux contrats validés qui se chevauchent (RG004). |
| Dossier — Affectation | 1,1 — 0,n | Une seule affectation principale à une date donnée ; historique conservé (RG005). |
| Dossier — Grade | 1,1 — 0,n | Grade et échelon historisés ; source du barème de paie à une date. |
| Acte de carrière — Affectation / Grade | 0,1 — 0,n | Une mutation ou promotion validée génère la nouvelle affectation ou le nouveau grade. |
| Dossier — Documents | 0,1 — 0,n | Fichiers dans MinIO/S3, métadonnées, version, expiration, confidentialité. |
| Équipe — Agents | 0,n — 0,n | Cellules d'urgence, équipes de rotation (COUSP), avec disponibilité. |

## 5. Temps de travail, pointage hybride et Edge

```mermaid
erDiagram
    WORK_SCHEDULES ||--|{ WORK_SHIFTS : "définit"
    EMPLOYEES ||--o{ EMPLOYEE_SCHEDULES : "suit"
    WORK_SCHEDULES ||--o{ EMPLOYEE_SCHEDULES : "appliqué"
    EMPLOYEES ||--o{ SHIFT_ASSIGNMENTS : "planifié"
    WORK_SHIFTS ||--o{ SHIFT_ASSIGNMENTS : "occurrence de"
    SITES ||--o{ EDGE_NODES : "héberge"
    SITES ||--o{ ATTENDANCE_DEVICES : "équipé de"
    EDGE_NODES o|--o{ ATTENDANCE_DEVICES : "collecte"
    EMPLOYEES ||--o{ EMPLOYEE_DEVICE_ENROLLMENTS : "enrôlé"
    ATTENDANCE_DEVICES o|--o{ EMPLOYEE_DEVICE_ENROLLMENTS : "reconnaît"
    EDGE_NODES ||--o{ SYNC_BATCHES : "transmet"
    SYNC_BATCHES o|--o{ ATTENDANCE_EVENTS : "contient"
    ATTENDANCE_DEVICES o|--o{ ATTENDANCE_EVENTS : "capture"
    EMPLOYEES o|--o{ ATTENDANCE_EVENTS : "pointe"
    ATTENDANCE_EVENTS o|--o{ ATTENDANCE_ADJUSTMENTS : "corrigé par"
    EMPLOYEES ||--o{ ATTENDANCE_SUMMARIES : "synthèse jour"
    EMPLOYEES ||--o{ ABSENCE_RECORDS : "absent"
    EMPLOYEES ||--o{ OVERTIME_RECORDS : "heures sup."
    PAYROLL_PERIODS o|--o{ OVERTIME_RECORDS : "paie"
```

**Flux.** Sources (terminal biométrique, badge, saisie manuelle justifiée, import, Web) →
`attendance_events` (brut, immuable) → rapprochement avec l'agent via
`employee_device_enrollments` → moteur de temps (planning, congés, missions, corrections) →
`attendance_summaries` (un statut unique par agent et par jour, RG007) → validation RH →
consommation par la paie.

**Synchronisation Cloud-Edge.**

| Exigence (§4.4) | Traduction dans le modèle |
|---|---|
| Idempotente | L'identifiant de l'événement est généré par l'Edge ; le Cloud insère avec `ON CONFLICT (id) DO NOTHING`. Le lot (`sync_batches.id`) est aussi généré par l'Edge. Unicité supplémentaire `(terminal, numéro de séquence)`. |
| Authentifiée | Chaque serveur Edge a une identité propre (`edge_nodes.auth_key_fingerprint`, unique). |
| Traçable | Chaque lot est enregistré avec ses compteurs (acceptés, doublons, rejetés) et son accusé de réception. |
| Reprise sur erreur | L'Edge garde ses événements jusqu'à l'accusé ; `last_synced_until` est le point de cohérence. |
| Horodatée | `occurred_at` (heure source) et `received_at` (heure de réception) sont distincts. |
| Pas de clôture de paie non synchronisée | `payroll_period_unsynced_nodes()` et le déclencheur de `payroll_runs` refusent la clôture tant qu'un Edge actif n'a pas transmis au-delà de la fin de période, sauf dérogation justifiée (`payroll_sync_waivers`). |
| Données biométriques | Aucun gabarit n'est stocké : le terminal vérifie l'empreinte et transmet seulement l'identifiant d'enrôlement. |

## 6. Congés et permissions

```mermaid
erDiagram
    LEAVE_TYPES ||--o{ LEAVE_REQUESTS : "type de"
    EMPLOYEES ||--o{ LEAVE_REQUESTS : "demande"
    EMPLOYEES o|--o{ LEAVE_REQUESTS : "assure l'intérim"
    LEAVE_TYPES ||--o{ LEAVE_BALANCE_MOVEMENTS : "décompte"
    EMPLOYEES ||--o{ LEAVE_BALANCE_MOVEMENTS : "droits et consommations"
    LEAVE_REQUESTS o|--o{ LEAVE_BALANCE_MOVEMENTS : "consomme"
    LEAVE_REQUESTS o|--o{ ABSENCE_RECORDS : "justifie"
    WORKFLOW_DEFINITIONS o|--o{ LEAVE_TYPES : "circuit de"
```

Le solde (`leave_balances`) est une **vue** calculée sur le registre `leave_balance_movements`
(ajout seul) : droits acquis, reports, consommations, annulations, ajustements (RG013). Deux
demandes actives d'un même agent ne peuvent pas se chevaucher. Le circuit (agent → avis du
chef de service → contrôle RH → décision) est un `workflow_definitions` paramétrable par type.

## 7. Paie intégrée et avantages

```mermaid
erDiagram
    SALARY_GRIDS ||--|{ SALARY_SCALES : "barème"
    JOB_GRADES ||--o{ SALARY_SCALES : "rémunère"
    PAYROLL_COMPONENTS ||--o{ PAYROLL_RULES : "versions de règle"
    EMPLOYEES ||--o{ EMPLOYEE_COMPENSATIONS : "perçoit"
    PAYROLL_COMPONENTS ||--o{ EMPLOYEE_COMPENSATIONS : "rubrique"
    EMPLOYEES ||--o{ EMPLOYEE_PAYMENT_METHODS : "payé sur"
    PAYROLL_PERIODS ||--o{ PAYROLL_RUNS : "contient"
    PAYROLL_RUNS ||--o{ PAYROLL_RUN_ITEMS : "produit"
    EMPLOYEES ||--o{ PAYROLL_RUN_ITEMS : "est payé"
    EMPLOYMENT_CONTRACTS ||--o{ PAYROLL_RUN_ITEMS : "relation payée"
    PAYROLL_RUN_ITEMS ||--|{ PAYROLL_CALCULATIONS : "détaille"
    PAYROLL_RULES o|--o{ PAYROLL_CALCULATIONS : "appliquée"
    PAYROLL_RUNS ||--o{ PAYROLL_APPROVALS : "validée par"
    PAYROLL_RUN_ITEMS ||--o{ PAYSLIPS : "génère (fr, en)"
    PAYROLL_RUN_ITEMS o|--o{ PAYROLL_ADJUSTMENTS : "corrigé par"
    PAYROLL_PERIODS ||--o{ PAYROLL_ADJUSTMENTS : "imputée sur"
    PAYROLL_RUNS ||--o{ PAYMENT_BATCHES : "payée par"
    PAYMENT_BATCHES ||--|{ PAYMENT_RECORDS : "contient"
    PAYROLL_RUN_ITEMS ||--o{ PAYMENT_RECORDS : "réglé par"
    PAYROLL_PERIODS ||--o{ PAYROLL_SYNC_WAIVERS : "dérogation"
    EDGE_NODES ||--o{ PAYROLL_SYNC_WAIVERS : "concerne"
```

**Moteur de calcul.**

1. Une **rubrique** (`payroll_components`) dit *quoi* : salaire de base, prime, indemnité,
   avantage, retenue, cotisation salariale ou patronale, impôt, remboursement d'avance.
2. Une **règle** (`payroll_rules`) dit *comment*, pour une période de validité : montant fixe,
   pourcentage d'une assiette, barème grade/échelon, barème par tranches, par unité (jour,
   garde, heure), formule, ou saisie. Une règle validée n'est plus modifiable : on crée une
   version (RG011). Auteur et valideur de la règle sont distincts.
3. Les **éléments individuels** (`employee_compensations`) attribuent une rubrique à un agent
   sur une période (RG010).
4. Une **exécution** (`payroll_runs`) calcule une population pour une période. Chaque ligne
   (`payroll_run_items`) respecte la formule Net = Brut − Retenues − Cotisations salariales −
   Impôts (contrainte `CHECK`). Chaque ligne de calcul (`payroll_calculations`) garde la
   version de règle utilisée, sa copie, l'assiette, le taux, la conversion de devise.
5. **Cycle** : brouillon → calculée → en revue → approuvée (valideur ≠ préparateur, T10) →
   clôturée (instantané des paramètres obligatoire, RG018). Approuvée ou clôturée, elle est
   verrouillée (RG009). Une erreur se corrige par une **régularisation** sur une période
   ultérieure, justifiée et approuvée par une autre personne.
6. **Double paiement** : un index unique interdit deux paies normales pour le même agent, la
   même période et le même contrat (RG012), et un paiement ne peut être émis qu'une fois par
   ligne de paie.
7. **Multi-devises** : CDF et USD peuvent coexister ; les conversions utilisent
   `currency_rates` et sont tracées ligne par ligne.

## 8. Recrutement, formations et compétences

```mermaid
erDiagram
    RECRUITMENT_PLANS ||--o{ RECRUITMENT_NEEDS : "planifie"
    DEPARTMENTS ||--o{ RECRUITMENT_NEEDS : "exprime"
    RECRUITMENT_NEEDS o|--o{ RECRUITMENT_OFFERS : "publiée en"
    POSITIONS o|--o{ RECRUITMENT_OFFERS : "à pourvoir"
    PEOPLE ||--o{ CANDIDATES : "identité"
    RECRUITMENT_OFFERS ||--o{ APPLICATIONS : "reçoit"
    CANDIDATES ||--o{ APPLICATIONS : "dépose"
    APPLICATIONS ||--o{ CANDIDATE_EVALUATIONS : "évaluée"
    APPLICATIONS o|--o| EMPLOYEES : "devient (engagement)"
    TRAINING_PROGRAMS ||--o{ TRAINING_SESSIONS : "sessions"
    TRAINING_PROGRAMS }o--o{ COMPETENCIES : "développe"
    TRAINING_SESSIONS o|--o{ EMPLOYEE_TRAININGS : "accueille"
    EMPLOYEES ||--o{ EMPLOYEE_TRAININGS : "suit"
    EMPLOYEES ||--o{ EMPLOYEE_CERTIFICATIONS : "détient"
    EMPLOYEES ||--o{ EMPLOYEE_COMPETENCIES : "maîtrise"
    COMPETENCIES ||--o{ EMPLOYEE_COMPETENCIES : "évaluée"
    COMPETENCIES o|--o{ TRAINING_NEEDS : "besoin"
```

Une candidature retenue crée le dossier agent en réutilisant la fiche `people` du candidat
(pas de double saisie de l'identité).

## 9. Évaluations, missions, discipline et départs

```mermaid
erDiagram
    PERFORMANCE_CYCLES ||--o{ PERFORMANCE_OBJECTIVES : "fixe"
    PERFORMANCE_CYCLES ||--o{ PERFORMANCE_REVIEWS : "campagne"
    EMPLOYEES ||--o{ PERFORMANCE_REVIEWS : "évalué"
    EMPLOYEES o|--o{ PERFORMANCE_REVIEWS : "évaluateur"
    PERFORMANCE_REVIEWS ||--o{ PERFORMANCE_REVIEW_SCORES : "note"
    PERFORMANCE_CRITERIA o|--o{ PERFORMANCE_REVIEW_SCORES : "critère"
    MISSIONS ||--|{ MISSION_PARTICIPANTS : "désigne"
    EMPLOYEES ||--o{ MISSION_PARTICIPANTS : "participe"
    MISSION_PARTICIPANTS ||--o{ MISSION_EXPENSES : "justifie"
    MISSIONS ||--o{ MISSION_REPORTS : "rapport"
    EMPLOYEES ||--o{ DISCIPLINARY_CASES : "fait l'objet"
    DISCIPLINARY_CASES ||--o{ DISCIPLINARY_DECISIONS : "aboutit à"
    EMPLOYEES ||--o{ AWARDS : "reçoit"
    EMPLOYEES ||--o| EMPLOYEE_EXITS : "quitte"
    EMPLOYEE_EXITS ||--o| RETIREMENT_RECORDS : "retraite"
    EMPLOYEE_EXITS o|--o| PAYROLL_RUN_ITEMS : "décompte final"
```

Les objectifs sont individuels **ou** collectifs (exactement l'un des deux). Les dossiers
disciplinaires et leurs décisions sont des données sensibles : permissions dédiées et
consultation journalisée. Un agent n'a qu'un départ actif ; son dossier reste consultable après
clôture selon les droits (RG009 v1).

## 10. Isolation multi-organisations (détail)

Trois niveaux complémentaires, testés par [`database/tests/scenarios.sql`](../../database/tests/scenarios.sql) :

1. **Clés composites.** Chaque table métier a `UNIQUE (organization_id, id)` et ses clés
   étrangères internes sont `(organization_id, xxx_id) → (organization_id, id)`. Il est donc
   physiquement impossible, même par erreur applicative, d'affecter un agent INSP à une
   direction du COUSP.
2. **Row Level Security PostgreSQL**, active et forcée sur toutes les tables. Laravel fixe en
   début de transaction `app.user_id`, `app.organization_ids` (institutions autorisées) et
   `app.platform_admin`. Sans contexte, aucune donnée métier n'est visible. Les référentiels
   nationaux (`organization_id` NULL) sont lisibles par tous et modifiables par
   l'administration nationale uniquement. Il n'existe aucun contournement implicite : un
   administrateur national reçoit la liste explicite des institutions consultées, et l'accès est
   tracé (`audit_logs.action = 'cross_org_access'`).
3. **Contrôles Laravel** (policies, permissions par rôle et périmètre) au-dessus de la RLS.

Cas particuliers : `people` est visible si la personne a un dossier agent ou candidat dans une
institution autorisée ; `users` si le compte est rattaché à une institution autorisée. Deux
fonctions d'amorçage contrôlées (`app_find_user_for_login`, `app_find_person_by_identity`)
servent à la connexion et à la détection de doublons d'identité sans exposer de fiche.

## 11. Règles de gestion et leur mise en œuvre

| Code | Règle | Mise en œuvre | Test |
|---|---|---|---|
| RG001 | Identifiant unique d'institution | `organizations.id`, `code` unique | — |
| RG002 | Dossier agent rattaché à une institution | `employees.organization_id NOT NULL` + RLS | T01 |
| RG003 | Matricule unique dans l'institution | `UNIQUE (organization_id, employee_number)` | ✔ |
| RG004 | Contrats historisés, non supprimés après validation | Exclusion de chevauchement, statuts, audit | — |
| RG005 | Affectations historisées, mutation validée | Exclusion sur l'affectation principale ; `CHECK` validation des actes | T04 ✔ |
| RG006 | Pointages bruts conservés | Déclencheur d'immuabilité (ni modification ni suppression) | ✔ |
| RG007 | Correction de présence justifiée et autorisée | `reason NOT NULL`, valideur ≠ demandeur ; statut journalier unique | ✔ |
| RG008 | Pas de clôture sans validation | Déclencheur `payroll_runs_guard` | ✔ |
| RG009 | Paie clôturée non modifiable | Déclencheurs de verrouillage runs/items/calculs | T11 ✔ |
| RG010 | Rémunération historisée | `employee_compensations` daté + audit | — |
| RG011 | Règles de paie versionnées | `UNIQUE (rubrique, version)`, déclencheur d'immuabilité, copie dans le calcul | ✔ |
| RG012 | Pas de double paiement | Index unique partiel sur les paies normales, paiement unique par ligne | ✔ |
| RG013 | Soldes calculés depuis les mouvements validés | Vue `leave_balances` sur registre en ajout seul | ✔ |
| RG014 | Accès inter-institutions interdit par défaut | RLS + clés composites | T02 ✔ |
| RG015 | Opérations sensibles auditées | Déclencheur `app_audit_row` sur 28 tables + audit applicatif des consultations | T15 ✔ |
| RG016 | Données Edge non synchronisées identifiables | `edge_nodes.last_synced_until`, `v_edge_sync_status`, blocage de clôture | ✔ |
| RG017 | Bulletins et documents financiers protégés | Documents privés, confidentialité, permissions sensibles | — |
| RG018 | Clôture conserve les paramètres utilisés | `parameters_snapshot` obligatoire à la clôture, `rule_snapshot` par ligne | ✔ |
