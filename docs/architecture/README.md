# Architecture applicative SIGRH

Étapes 5 à 7 du cahier des charges (§14), après la conception de la base de données
([docs/database](../database/README.md)).

| Document | Contenu |
|---|---|
| [01-backend-laravel.md](01-backend-laravel.md) | Monolithe modulaire Laravel : modules, contexte multi-organisations et RLS, Sanctum, permissions, modèles, jobs, langues |
| [02-frontend-nextjs.md](02-frontend-nextjs.md) | Next.js : arborescence, navigation par espace, sessions, langues, composants |
| [03-specification-api.md](03-specification-api.md) | Conventions REST, erreurs, pagination, idempotence, endpoints livrés et catalogue cible |
| [openapi.yaml](openapi.yaml) | Contrat OpenAPI 3.1 des endpoints livrés |

## Vue d'ensemble

```mermaid
flowchart LR
    B[Navigateur] -->|HTTPS, cookie httpOnly| N[Next.js<br/>/fr /en]
    N -->|Bearer + X-Organization-Id<br/>+ Accept-Language| L[API Laravel /api/v1]
    L -->|rôle sigrh_api<br/>app.user_id, app.organization_ids| P[(PostgreSQL<br/>RLS forcée)]
    L --> R[(Redis<br/>cache, files)]
    L --> M[(MinIO<br/>documents)]
    W[Workers Laravel] --> P
    W --> R
    E[Serveurs Edge] -->|POST /edge/sync idempotent| L
```

## Lot L01 livré

- Migrations Laravel qui exécutent le MPD SQL tel quel (`database/schema/*.sql`), plus
  `12_application.sql` (fonction d'amorçage des rattachements, droits par défaut).
- Connexion Sanctum avec historique, verrouillage, limitation de débit, audit.
- Contexte d'institution poussé dans PostgreSQL à chaque requête ; accès national tracé.
- Permissions du catalogue, rôles modèles nationaux, `Gate::before`.
- Réponses, erreurs et validations en français et en anglais.
- Interface Next.js : connexion, tableau de bord, mon compte, changement d'institution et de
  langue, menu complet des 18 modules (pages « à venir » pour les lots suivants).
- 27 tests backend sur PostgreSQL réel avec RLS, CI GitHub Actions, Docker Compose.

## Lots livrés ensuite

| Lot | Contenu |
|---|---|
| L02 | Structure administrative : sites, types d'unités, organigramme, catégories, grades, postes |
| L03 | Dossiers agents (M03), gestion documentaire (M16), paramètres et listes de valeurs (M01), portail « Mon dossier » ; socle générique `CrudController` (API) et moteur de ressources déclaratives (`frontend/src/lib/resources`) réutilisés par les lots suivants |
| L04 | Contrats (M05) et carrières (M06) : types de contrats, cycle de vie et renouvellement des contrats, actes de carrière validés puis appliqués à l'affectation, au grade et au statut ; onglet Carrière du dossier et de « Mon dossier » |
| L05 | Présences (M07) : régimes horaires, postes, planning, équipes, jours fériés, pointeuses et enrôlements ; pointages bruts immuables (saisie manuelle justifiée, import CSV idempotent, pointage Web paramétrable) ; corrections validées par une autre personne ; moteur de calcul des journées, heures supplémentaires, synthèse mensuelle ; portail « Mes présences » |
| L06 | Congés (M08) : types paramétrables, demandes avec décompte automatique et contrôles, soldes calculés et registre des mouvements en ajout seul, attribution annuelle et report plafonné, annulation et rappel anticipé ; moteur de circuits de validation réutilisable (supérieur, chef d'unité, rôle, compte ; avis ou décision) et boîte « Mes validations » ; portail « Mes demandes » |
| L07 | Paie (M09) et avantages (M10) : grilles et rubriques, règles de calcul versionnées (montant, taux, grille, tranches, quantité, formule) sans valeur officielle pré-remplie, éléments individuels validés, régularisations, calcul idempotent et reproductible, validations à plusieurs niveaux distinctes du préparateur, clôture bloquée si les serveurs Edge ne sont pas synchronisés, bulletins FR/EN imprimables, lots de paiement et fichier banque ; portail « Mes bulletins » |
| L09 | Recrutement (M04) : plans et besoins validés par une autre personne, offres bilingues, candidats (identité réutilisée, consentement), candidatures, évaluations, classement, décision et engagement qui crée le dossier agent et un contrat en brouillon, fiche d'engagement imprimable |
| L10 | Formations et compétences (M11) : référentiel national et local, catalogue, sessions avec capacité, inscriptions et formations externes, résultats qui mettent à jour les compétences et créent les attestations, certifications avec alertes d'expiration, besoins de formation, cartographie des compétences par unité ; section du dossier agent et « Mon dossier » |
| L11 | Évaluations (M12) : campagnes à échelle paramétrable, critères, objectifs, évaluation par le supérieur avec moyenne pondérée et appréciation, auto-évaluation, prise de connaissance ou contestation par l'agent ; discipline et distinctions (M14) : dossiers sensibles journalisés, audition obligatoire avant sanction dans une procédure, décisions, recours ; sections du dossier agent et portail « Mes évaluations » |
| L12 | Missions (M13) : ordres de mission, participants avec indemnités saisies, circuit de validation, contrôle de disponibilité (missions et congés), dépenses justifiées, rapport, clôture, ordre imprimable FR/EN, portail « Mes missions » ; départs et retraites (M15) : départ validé avec prise d'effet à date (statut, affectation, grade, contrat), commande quotidienne, dossier de pension, prévisions selon l'âge limite paramétré, certificat de cessation de service |
| L13 | Reporting (M17) : tableau de bord des indicateurs clés, effectifs par dimension et pyramide des âges, postes vacants, présences mensuelles par unité, départs prévus et constatés ; exports CSV contrôlés (registre, journal d'audit, motif obligatoire pour la liste nominative, lien à usage unique) |
| L14 | Audit et synchronisation Edge (M18) : journal d'audit consultable et filtrable (consultation elle-même tracée), serveurs Edge par site avec clé de synchronisation affichée une seule fois (seule l'empreinte est stockée), réception idempotente des lots de pointages (lot renvoyé ou pointage déjà reçu jamais doublé, rejets motivés), rapprochement des agents et recalcul des journées, configuration descendante (terminaux, enrôlements), état de synchronisation et lots reçus |

## Reste à faire dans le lot L01 (historique)

- Second facteur TOTP (les comptes `mfa_enabled` sont aujourd'hui refusés à la connexion).
- Réinitialisation du mot de passe par e-mail (FR/EN).
- Administration des utilisateurs et rôles (écrans M01), prévue avec le lot L02.
