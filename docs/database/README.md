# Conception de la base de données SIGRH

Livrables de la phase 3 du cahier des charges (MCD, MLD, MPD, dictionnaire de données) pour
le Système Intégré de Gestion des Ressources Humaines des institutions publiques de santé de
la RDC (INSP, COUSP et autres).

| Document | Contenu |
|---|---|
| [01-mcd.md](01-mcd.md) | Modèle conceptuel : entités, associations, cardinalités (diagrammes Mermaid), règles de gestion, isolation multi-organisations, moteur de paie, synchronisation Edge |
| [02-dictionnaire-de-donnees.md](02-dictionnaire-de-donnees.md) | Chaque table et colonne : type, clé, obligation, défaut, description, contraintes, index, RLS (généré) |
| [03-mld.md](03-mld.md) | Modèle logique relationnel : clés primaires, étrangères et candidates (généré) |
| [04-decisions-ouvertes.md](04-decisions-ouvertes.md) | Choix confirmés et décisions métier ou techniques à obtenir |
| [`database/schema/`](../../database/schema) | MPD PostgreSQL : SQL exécutable (tables, contraintes, déclencheurs, vues, RLS) |
| [`database/tests/scenarios.sql`](../../database/tests/scenarios.sql) | Scénarios de recette T01-T15 joués sur la base |

## Chiffres

104 tables et 10 vues, réparties en 9 domaines :

| Fichier | Domaine | Modules |
|---|---|---|
| `00_fondations.sql` | Extensions, domaines (`i18n_text`, devises), contexte de session, utilitaires | — |
| `01_organisation.sql` | Institutions, sites, provinces, organigramme, grades, postes, référentiels | M01, M02 |
| `02_securite_workflows.sql` | Comptes, rôles, permissions, rattachements, connexions, circuits de validation | M01, M18 |
| `03_personnel_carrieres.sql` | Personnes, dossiers agents, documents, contrats, affectations, grades, carrière, équipes | M03, M05, M06, M16 |
| `04_temps_presences_edge.sql` | Horaires, plannings, terminaux, serveurs Edge, pointages, corrections, synthèses | M07, M18 |
| `05_conges.sql` | Types de congés, demandes, registre des droits, soldes | M08 |
| `06_paie.sql` | Grilles, rubriques, règles versionnées, exécutions, calculs, régularisations, bulletins, paiements | M09, M10 |
| `07_recrutement_formations.sql` | Besoins, offres, candidats, candidatures, compétences, formations, certifications | M04, M11 |
| `08_evaluations_missions_discipline_departs.sql` | Évaluations, missions, discipline, distinctions, départs, retraites | M12-M15 |
| `09_transverse_audit.sql` | Notifications et modèles FR/EN, audit, exports, intégrations | M16-M18 |
| `10_vues.sql` | Annuaire, effectifs, postes vacants, retraites prévisionnelles, présences, état Edge | M17 |
| `11_rls_droits.sql` | Rôle applicatif, politiques RLS, fonctions d'amorçage | — |

## Conventions

- **PostgreSQL 15 ou plus** (vues `security_invoker`), extensions `btree_gist` et `citext`.
- Noms de tables et colonnes en anglais `snake_case` (conventions Laravel/Eloquent),
  documentation en français. Clés primaires UUID.
- Toute table métier : `organization_id NOT NULL`, `UNIQUE (organization_id, id)`, clés
  étrangères composites vers la même institution.
- Libellés traduisibles : type `i18n_text` = `{"fr": "…", "en": "…"}` (compatible
  `spatie/laravel-translatable`). Lecture avec repli : `i18n(name, 'en')`.
- Statuts techniques : codes anglais contrôlés par `CHECK`, traduits dans l'interface
  (fichiers de traduction Next.js). Données de référence métier : tables paramétrables.
- Périodes : `start_date`/`end_date` (ou `valid_from`/`valid_to`), `NULL` = en cours,
  contraintes d'exclusion contre les chevauchements.
- Tables en ajout seul (journaux, registres) : déclencheur `app_forbid_change`.

## Contexte de session attendu de Laravel

```sql
BEGIN;
SET LOCAL app.user_id          = '<uuid de l''utilisateur>';
SET LOCAL app.organization_ids = '{<uuid de l''institution active>}';
SET LOCAL app.platform_admin   = 'off';
-- requêtes de la requête HTTP…
COMMIT;
```

L'application se connecte avec un rôle membre de `sigrh_app` (sans `BYPASSRLS`). Les
migrations s'exécutent avec le rôle propriétaire.

## Vérifier le schéma

```bash
# PostgreSQL 15+ local, utilisateur avec droit de créer des bases
database/scripts/test.sh                       # charge le schéma et joue les 45 scénarios
python3 database/scripts/generate_docs.py sigrh_schema_test   # régénère dictionnaire et MLD
```

Le dictionnaire et le MLD sont générés depuis les commentaires SQL : pour modifier une
description, modifier l'appel `doc(...)` dans le fichier SQL puis régénérer.
