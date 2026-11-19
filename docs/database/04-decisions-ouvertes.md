# Hypothèses retenues et décisions ouvertes

## Choix structurants confirmés (19/11/2026)

| Élément | Choix | Conséquence sur la base |
|---|---|---|
| Périmètre institutionnel | Multi-organisations (INSP, COUSP, autres) | `organization_id` partout, clés composites, RLS forcée |
| Paie | Intégrée : calcul et gestion complète | Domaine paie complet : grilles, rubriques, règles versionnées, exécutions, bulletins, paiements |
| Présences | Hybride : biométrie et saisie manuelle | Pointages bruts immuables, sources multiples, corrections validées |
| Hébergement | Hybride : Cloud et serveurs locaux | `edge_nodes`, `sync_batches`, idempotence, blocage de clôture si non synchronisé |
| Plateforme | Application Web | Aucun élément spécifique mobile dans le modèle |
| Niveau | Enterprise | Audit généralisé, séparation des tâches, workflows configurables |
| Langues | Français et anglais partout | Libellés `i18n_text`, langue par utilisateur et par agent, modèles FR/EN |

## Décisions métier à obtenir (aucune valeur n'a été inventée)

Le schéma accueille ces règles sous forme de **paramètres** ; il ne contient aucune valeur
officielle. Chaque point doit être fourni par les services RH, financiers et juridiques.

| Code | Sujet | Où cela se paramètre | Bloquant pour |
|---|---|---|---|
| D-STAT-1 | Catégories d'agents, statuts et situations administratives applicables (statutaires, contractuels, consultants…) | `job_categories`, `contract_types`, `reference_values` (domaine `administrative_situation`) | Lot L03-L04 |
| D-STAT-2 | Grades, échelons et règles d'avancement | `job_grades`, `employee_grades` | L04, L07 |
| D-PAIE-1 | Grilles salariales officielles et leurs dates d'effet | `salary_grids`, `salary_scales` | L07 |
| D-PAIE-2 | Primes et indemnités : liste, conditions, montants ou taux | `payroll_components`, `payroll_rules` | L07 |
| D-PAIE-3 | Règles fiscales (barème, abattements) et cotisations sociales (taux, assiettes, plafonds) | `payroll_rules` (`bracket_scale`, `percentage`) | L07 |
| D-PAIE-4 | Devise de paie (CDF, USD ou les deux) et source du taux de change | `organizations.default_currency`, `currency_rates` | L07 |
| D-PAIE-5 | Niveaux de validation de la paie et autorités | `payroll_approvals` (niveaux), rôles | L07-L08 |
| D-PAIE-6 | Modalités de paiement (banques, mobile money) et formats de fichiers | `payment_batches`, `employee_payment_methods` | L08 |
| D-CONG-1 | Droits à congés par type, acquisition, report, jours fériés | `leave_types`, `public_holidays` | L06 |
| D-CONG-2 | Circuits de validation des congés et permissions | `workflow_definitions`, `workflow_steps` | L06 |
| D-TEMPS-1 | Horaires, tolérance de retard, règles des gardes et heures supplémentaires (COUSP) | `work_schedules`, `work_shifts`, `organization_settings` | L05 |
| D-TEMPS-2 | Modèles de pointeuses réellement utilisés (protocole, SDK, fonctionnement hors ligne) | `attendance_devices` | L05, L14 |
| D-RET-1 | Âge limite et conditions de départ à la retraite, calcul des droits | `organization_settings` (`retirement.age_limit`), `retirement_records` | L12 |
| D-DISC-1 | Sanctions autorisées et procédure disciplinaire | `reference_values` (domaine `sanction_type`) | L11 |
| D-DOC-1 | Durées de conservation des dossiers et documents | `document_types.retention_years` | L03 |
| D-BIO-1 | Validation juridique du traitement des données biométriques | Hors base (aucun gabarit stocké) | L05 |

## Choix techniques à confirmer

| Code | Sujet | Proposition actuelle |
|---|---|---|
| D-I18N-1 | Faut-il exiger les deux langues pour chaque libellé de référence ? | Non : au moins une langue obligatoire, repli sur le français puis l'anglais (fonction `i18n()`). L'interface peut signaler les traductions manquantes. |
| D-I18N-2 | Langue des documents officiels générés (décisions, bulletins) | Langue de l'agent (`employees.preferred_locale`), sinon celle de l'institution ; les deux versions peuvent coexister avec le même numéro. |
| D-TECH-1 | Partitionnement des tables volumineuses | `attendance_events` et `audit_logs` à partitionner par mois dès la mise en production. |
| D-TECH-2 | Chiffrement des données sensibles | Chiffrement applicatif (Laravel) des numéros de compte et secrets MFA ; chiffrement disque et sauvegardes côté infrastructure. |
| D-TECH-3 | Clés UUID | UUID générés par l'application (Laravel `HasUuids`, de préférence UUID v7 pour l'ordre d'insertion) ; défaut `gen_random_uuid()` côté base. Les événements Edge gardent l'UUID produit à la source. |
| D-TECH-4 | Traduction du schéma en migrations Laravel | Les fichiers SQL sont la référence de conception ; ils seront convertis en migrations (`DB::statement` pour RLS, exclusions et déclencheurs) au lot L01. |
