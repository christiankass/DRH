# SIGRH · Guide utilisateur

*Système intégré de gestion des ressources humaines des institutions de santé publique de la RDC.*
[English version](../en/user-guide.md)

> **À propos des captures.** Toutes les captures de ce guide ont été prises dans l'application réelle,
> avec une institution de démonstration (INSP) et des agents **fictifs**. Les montants, taux,
> barèmes, droits à congé et décisions qui apparaissent sont des **exemples** marqués comme tels :
> les règles officielles (paie, fiscalité, congés, retraite) ne sont jamais pré-remplies et se
> paramètrent dans chaque institution.

## Sommaire

1. [Connexion, sécurité et navigation](#1-connexion-sécurité-et-navigation)
2. [Structure de l'institution, utilisateurs et rôles](#2-structure-de-linstitution-utilisateurs-et-rôles)
3. [Personnel : dossiers des agents](#3-personnel--dossiers-des-agents)
4. [Documents](#4-documents)
5. [Contrats et statuts](#5-contrats-et-statuts)
6. [Carrières](#6-carrières)
7. [Présences et temps](#7-présences-et-temps)
8. [Congés, permissions et circuits de validation](#8-congés-permissions-et-circuits-de-validation)
9. [Paie](#9-paie)
10. [Avantages sociaux](#10-avantages-sociaux)
11. [Recrutement](#11-recrutement)
12. [Formations et compétences](#12-formations-et-compétences)
13. [Évaluations](#13-évaluations)
14. [Discipline et distinctions](#14-discipline-et-distinctions)
15. [Missions](#15-missions)
16. [Retraite et départs](#16-retraite-et-départs)
17. [Tableaux de bord et rapports](#17-tableaux-de-bord-et-rapports)
18. [Audit et synchronisation (Edge)](#18-audit-et-synchronisation-edge)
19. [Paramètres](#19-paramètres)
20. [Annexe : comptes de démonstration et rôles](#20-annexe--comptes-de-démonstration-et-rôles)

---

## 1. Connexion, sécurité et navigation

### Se connecter

Ouvrez l'adresse de SIGRH communiquée par votre administrateur, saisissez votre adresse e-mail et
votre mot de passe, puis cliquez sur **Se connecter**. Sous le formulaire, vous pouvez choisir la
langue (**Français** / **English**) et le thème d'affichage (**Clair**, **Sombre** ou **Système** ;
clair par défaut).

![Page de connexion](../captures/fr/01-connexion.png)

En cas d'erreur, le message reste volontairement général (« Adresse e-mail ou mot de passe
incorrect ») pour ne pas révéler si un compte existe. Après plusieurs échecs, le compte est
verrouillé temporairement ; un administrateur peut le déverrouiller depuis **Utilisateurs**.
Le lien **Mot de passe oublié ?** envoie un lien de réinitialisation par e-mail.

![Erreur de connexion](../captures/fr/01-connexion-erreur.png)

### Le tableau de bord et le menu

Après connexion, le **tableau de bord** affiche les modules auxquels vos droits vous donnent accès.
Le menu de gauche est organisé en rubriques :

- **Mon espace** : votre compte, votre dossier, vos demandes, vos validations, vos présences, vos
  bulletins, vos évaluations et vos missions (portail de l'agent) ;
- **Gestion RH**, **Paie**, **Pilotage**, **Administration** : les modules de gestion, selon vos rôles.

La barre du haut permet de **changer d'institution** (si votre compte est rattaché à plusieurs),
de changer de langue (**FR** / **EN**) et de thème, et de vous déconnecter. Après une période
d'inactivité, la session se ferme automatiquement.

![Tableau de bord](../captures/fr/01-tableau-de-bord.png)

### Mon compte

**Mon compte** présente votre nom, votre adresse e-mail, l'état de la vérification en deux
étapes, votre **langue préférée** (utilisée pour l'interface, les notifications et vos documents),
les institutions auxquelles vous êtes rattaché et la liste de vos permissions dans l'institution active.

![Mon compte](../captures/fr/01-mon-compte.png)

### Vérification en deux étapes (MFA) et mot de passe

Dans **Sécurité du compte**, cliquez sur **Activer la vérification en deux étapes**, scannez le
QR code avec une application d'authentification (Google Authenticator, Microsoft Authenticator,
FreeOTP…), puis saisissez le code à 6 chiffres pour confirmer. Conservez les **codes de secours**
affichés : ils permettent de se connecter si le téléphone est perdu.

> **Important.** Les permissions sensibles (paie, discipline, administration des droits…) restent
> **inactives** tant que la vérification en deux étapes n'est pas activée sur le compte.

Le même écran permet de changer son mot de passe (12 caractères minimum, avec majuscules,
minuscules et chiffres). Après le changement, vos autres sessions sont fermées.

![Sécurité du compte](../captures/fr/01-securite-mfa.png)

---

## 2. Structure de l'institution, utilisateurs et rôles

Menu **Administration → Institutions et organigramme**.

### Vue d'ensemble

La fiche de l'institution résume sa nature, sa langue par défaut, sa devise de paie et son fuseau
horaire, ainsi que les indicateurs de structure (unités, sites, postes, postes vacants, grades).
Les onglets donnent accès à chaque référentiel.

![Vue d'ensemble de l'institution](../captures/fr/02-institution.png)

### Organigramme

L'organigramme est daté : choisissez une date et cliquez sur **Afficher** pour voir la structure
en vigueur à ce moment. Chaque unité affiche son responsable et le taux de pourvoi de ses postes.

![Organigramme](../captures/fr/02-organigramme.png)

### Unités, niveaux de structure, sites

- **Niveaux de structure** : les types d'unités et leur niveau hiérarchique (Direction générale,
  Direction, Service…).
- **Unités** : chaque unité a une unité parente et une date de début ; une unité supprimée est
  **fermée à une date**, son historique est conservé. Le système refuse les boucles dans l'organigramme.
- **Sites** : siège, représentations provinciales, laboratoires…, rattachés à l'une des 26 provinces.

![Unités](../captures/fr/02-unites.png)

![Sites](../captures/fr/02-sites.png)

### Postes, grades et catégories

Les **postes** sont budgétés par unité : la liste indique l'effectif budgété, occupé et vacant
(filtre **Postes vacants uniquement**). Les **grades** et **catégories** reprennent la
nomenclature de l'institution (celle des captures est un exemple).

![Postes](../captures/fr/02-postes.png)

### Utilisateurs

Menu **Administration → Utilisateurs**. Cliquez sur **Inviter un utilisateur** : la personne reçoit
un e-mail pour choisir son mot de passe. La liste indique les rôles, le statut, l'activation de la
vérification en deux étapes et la dernière connexion. Depuis la fiche d'un utilisateur, on peut
modifier ses rôles, le rattacher à un dossier agent (pour le portail **Mon espace**), le
déverrouiller ou réinitialiser sa vérification en deux étapes.

![Utilisateurs](../captures/fr/02-utilisateurs.png)

### Rôles et permissions

Les **rôles modèles nationaux** (Directeur RH, Gestionnaire RH, Gestionnaire de paie, Valideur de
paie, Directeur général, Chef de service, Auditeur, Agent) sont communs à toutes les
institutions. Pour les adapter, cliquez sur **Copier pour mon institution**, puis cochez ou
décochez les permissions, regroupées par module (M01 à M18).

![Rôle et permissions](../captures/fr/02-role.png)

---

## 3. Personnel : dossiers des agents

Menu **Gestion RH → Personnel**.

### Liste du personnel

Recherchez par nom, prénom ou matricule et filtrez par unité, site, statut et sexe. Cliquez sur
un nom pour ouvrir le dossier.

![Liste du personnel](../captures/fr/03-personnel.png)

### Engager un agent

**Engager un agent** ouvre le formulaire de création : identité (nom, postnom, prénom, sexe,
naissance, nationalité, pièce d'identité), situation administrative (matricule, laissé vide pour
une numérotation automatique, date d'engagement, langue des documents de l'agent) et affectation
initiale (unité, poste, site, supérieur hiérarchique, grade et échelon).

> Si la pièce d'identité correspond à une personne déjà connue (agent d'une autre institution),
> le nouveau dossier lui est rattaché sans dupliquer son identité.

![Engager un agent](../captures/fr/03-engager-agent.png)

### Le dossier de l'agent

Le dossier regroupe, par onglets : identité, coordonnées, documents (avec les pièces
obligatoires manquantes), historique des statuts, et les sections apportées par les autres
modules (carrière, formations, évaluations, discipline, missions, départ), selon vos droits.

![Dossier d'un agent](../captures/fr/03-dossier-agent.png)

---

## 4. Documents

Menu **Gestion RH → Documents**.

- **Bibliothèque** : tous les documents de l'institution, avec recherche, filtre par catégorie et
  statut, et l'option **Expirés ou bientôt expirés**. Chaque document a des **versions**
  (une nouvelle version n'efface pas l'ancienne), une date d'expiration éventuelle et un niveau de
  confidentialité qui détermine qui peut le consulter. **Déposer un document** l'attache à un agent.
- **Pièces manquantes** : les pièces obligatoires absentes ou expirées dans les dossiers des agents en service.
- **Types de pièces** : catégorie, caractère obligatoire, date d'expiration, confidentialité, durée de conservation.

![Bibliothèque de documents](../captures/fr/04-documents.png)

![Pièces manquantes](../captures/fr/04-documents-manquants.png)

---

## 5. Contrats et statuts

Menu **Gestion RH → Contrats et statuts**.

Un contrat suit le cycle **brouillon → soumis → validé (actif) → terminé ou renouvelé**. Il est
saisi par la RH, puis validé par une autre personne habilitée. Un contrat validé n'est jamais
supprimé. L'option **Fin prochaine** liste les contrats arrivant à échéance.

![Liste des contrats](../captures/fr/05-contrats.png)

Sur la fiche d'un contrat actif, les actions disponibles sont : **Renouveler** (nouvelle
référence et nouvelles dates), **Suspendre**, **Mettre fin** ou **Rompre le contrat**.
L'onglet **Types de contrat et statuts** définit les types (CDI, CDD…) et s'ils ont une date de fin.

![Fiche d'un contrat](../captures/fr/05-contrat.png)

---

## 6. Carrières

Menu **Gestion RH → Carrières**.

Les **actes de carrière** (nomination, promotion, avancement d'échelon, mutation, détachement…)
sont saisis avec leur date d'effet et la référence de la décision, puis soumis et validés par une
personne autre que l'auteur. Une fois validé, l'acte est **appliqué** : l'affectation ou le grade
précédent est clos la veille et l'historique est conservé.

![Actes de carrière](../captures/fr/06-carrieres.png)

---

## 7. Présences et temps

Menu **Gestion RH → Présences et temps**.

### Synthèse

L'onglet **Synthèse** permet de **calculer les journées** d'une période (62 jours au plus) à
partir des pointages, du planning, des congés, des missions et des corrections, d'**importer des
pointages** depuis un fichier CSV (ré-importer le même fichier ne crée pas de doublon) et de
consulter la synthèse du mois par unité.

![Synthèse des présences](../captures/fr/07-presences.png)

### Journées, pointages et corrections

- **Journées** : une ligne par agent et par jour, avec le statut du jour (présent, absent, en
  congé, en mission…), les heures d'entrée et de sortie, les minutes travaillées, de retard et
  supplémentaires.
- **Pointages** : les pointages bruts (pointeuses, saisie Web, saisie manuelle justifiée) ; ils ne
  sont jamais modifiés.
- **Corrections** : pointage oublié, annulation, changement d'heure ou excuse ; chaque correction
  est justifiée puis validée par une autre personne que le demandeur.
- Autres onglets : heures supplémentaires (à valider), absences, planning, régimes horaires et
  postes de travail, horaires des agents, équipes, jours fériés, pointeuses et enrôlements des badges.

![Journées](../captures/fr/07-presences-jours.png)

![Corrections](../captures/fr/07-presences-corrections.png)

### Mes présences (portail de l'agent)

Chaque agent consulte ses journées et ses pointages du mois et peut **demander une correction**
(pointage oublié, absence à excuser) ; la demande est examinée par une autre personne.

![Mes présences](../captures/fr/07-mes-presences.png)

---

## 8. Congés, permissions et circuits de validation

Menu **Gestion RH → Congés et permissions**.

### Soldes

Les soldes sont **calculés** à partir du registre des mouvements (dotations, consommations,
reports, ajustements) : aucun solde n'est saisi directement. Les actions de la page permettent
d'attribuer les droits de l'exercice et de reporter les reliquats selon les règles du type de congé.

![Soldes de congé](../captures/fr/08-conges-soldes.png)

### Demandes

Une demande soumise suit le **circuit de validation** de son type ; le solde n'est débité qu'à
l'accord, et il est recrédité en cas d'annulation ou de rappel. La RH peut saisir une demande pour
un agent, l'annuler, l'interrompre (rappel) ou enregistrer le retour.

![Demandes de congé](../captures/fr/08-conges-demandes.png)

### Mes demandes (portail de l'agent)

L'agent voit ses soldes, dépose une **nouvelle demande** (les jours fériés sont exclus du
décompte, demi-journées possibles) et suit l'état de ses demandes.

![Mes demandes](../captures/fr/08-mes-demandes.png)

### Mes validations

Chaque validateur retrouve dans **Mes validations** les demandes en attente de son avis ou de sa
décision (congés, missions…). Il peut **Valider**, **Renvoyer pour complément** ou **Rejeter**
(motif obligatoire). Le demandeur ne valide jamais sa propre demande.

![Mes validations](../captures/fr/08-mes-validations.png)

### Circuits de validation

Les circuits se paramètrent dans **Paramètres → Circuits de validation**, et leurs étapes dans **Étapes des circuits** : pour chaque objet
(congé, mission…), une suite d'étapes, chacune confiée au supérieur direct, à un rôle ou à une
personne, sous forme d'**avis** ou de **décision**. Dans l'exemple : avis du chef direct, puis
décision de la Direction générale.

![Circuit de validation des congés](../captures/fr/08-circuit.png)

---

## 9. Paie

Menu **Paie → Paie**. Ce module exige la vérification en deux étapes.

> **Règles officielles.** Les rubriques, taux, barèmes et tranches d'impôt de ce guide sont des
> **exemples**. Chaque institution saisit ses propres règles à partir des textes en vigueur ;
> rien n'est pré-rempli.

### Paramétrage

- **Rubriques** : gains, retenues, cotisations salariales et patronales, impôts ; imposable ou
  non, soumis à cotisation ou non, section du bulletin.
- **Règles de calcul** : montant fixe, pourcentage, grille salariale, barème par tranches,
  quantité, formule ou saisie. Une règle est **versionnée** ; elle doit être validée par une autre
  personne que son auteur et ne se modifie plus ensuite : on crée une nouvelle version.
- **Grilles salariales** et **Barèmes** : salaire de base par grade et échelon.
- **Taux de change** (paie en CDF et éléments en USD) et **Modes de paiement** des agents
  (virement bancaire, mobile money ; numéro de compte masqué, vérifié par une autre personne).

![Règles de calcul](../captures/fr/09-paie-regles.png)

![Barèmes](../captures/fr/09-paie-grilles.png)

### Cycle d'une paie

1. **Périodes** : créer la période (par exemple 2026-11) avec sa date de paiement.
2. **Régularisations** : rappels, corrections, retenues, primes exceptionnelles ou avances
   rattachés à une période, validés par une autre personne.
3. **Exécutions** : le gestionnaire de paie crée l'exécution et lance le **calcul** (les absences
   validées proratisent le salaire), contrôle les anomalies, puis **soumet**.
4. **Validation** : un valideur différent du préparateur approuve (le nombre de niveaux de
   validation est un paramètre de l'institution), ou renvoie la paie.
5. **Clôture** : les contrôles avant clôture vérifient notamment que tous les serveurs Edge ont
   transmis leurs pointages. Une paie clôturée ne se recalcule plus.
6. **Paiements** : génération des lots de paiement par mode (banque, mobile money), validés puis
   confirmés.

![Exécutions de paie](../captures/fr/09-paie-calculs.png)

![Détail d'une paie en validation](../captures/fr/09-paie-calcul-detail.png)

![Lots de paiement](../captures/fr/09-paie-virements.png)

### Mes bulletins (portail de l'agent)

L'agent consulte ses bulletins des paies clôturées et peut les **imprimer ou enregistrer en PDF**.
Le bulletin détaille les gains, retenues et charges patronales, avec la version de chaque règle utilisée.

![Mes bulletins](../captures/fr/09-mes-bulletins.png)

![Bulletin de paie](../captures/fr/09-bulletin.png)

---

## 10. Avantages sociaux

Menu **Paie → Avantages sociaux**.

Les **éléments individuels** (primes, indemnités, avantages en nature, retenues) sont attribués à
un agent sur décision, avec une rubrique, un montant (en CDF ou dans une autre devise convertie au
taux du jour), une période de validité et la référence de la décision. Ils entrent dans la paie
après **validation par une autre personne** que leur auteur ; deux éléments de la même rubrique ne
peuvent pas se chevaucher.

![Avantages sociaux](../captures/fr/10-avantages.png)

---

## 11. Recrutement

Menu **Gestion RH → Recrutement**.

Le recrutement suit la chaîne **plan → besoin → offre → candidatures → évaluations → classement →
engagement** :

1. **Plans de recrutement** par exercice, puis **Besoins** par unité et poste, validés par une
   autre personne que le demandeur.
2. **Offres** bilingues (français et anglais), créées à partir d'un besoin validé, puis publiées.
3. **Candidats** et **Candidatures** : le candidat donne son consentement au traitement de ses données.
4. **Évaluations** : tri, épreuve écrite, entretien… ; **Classer les candidats** calcule la note
   consolidée sur 100 et le rang.
5. **Engagement** : le candidat retenu devient agent ; son dossier est créé à partir de son
   identité sans ressaisie, avec éventuellement un contrat en brouillon.

![Offres d'emploi](../captures/fr/11-recrutement-offres.png)

![Fiche d'une offre](../captures/fr/11-offre.png)

![Candidatures classées](../captures/fr/11-candidatures.png)

---

## 12. Formations et compétences

Menu **Gestion RH → Formations**.

- **Cartographie** : dernier niveau évalué de chaque agent par compétence, avec la couverture par
  unité.
- **Catalogue** (programmes et compétences visées), **Sessions** (dates, lieu, capacité,
  formateur, coût), **Participations** (inscriptions et résultats), **Certifications** (avec date
  d'expiration), **Évaluations de compétences**, **Besoins** de formation, **Référentiel** des compétences.

À la fin d'une session, les résultats mettent à jour le niveau des compétences des participants
(sans jamais le baisser) et les besoins correspondants sont traités.

![Cartographie des compétences](../captures/fr/12-formations-matrice.png)

![Sessions de formation](../captures/fr/12-sessions.png)

---

## 13. Évaluations

Menu **Gestion RH → Évaluations**.

1. **Campagnes** : période, échelle de notation (par exemple sur 20) et appréciations (Très bien, Bien…).
2. **Critères** et **Objectifs** individuels (indicateur, cible, pondération), convenus avec l'agent.
3. **Évaluations** : une fois la campagne lancée, le supérieur note chaque critère et objectif ;
   la note globale est la moyenne pondérée. L'évaluateur ne peut pas être l'agent évalué.
4. Après transmission, l'agent en prend connaissance dans **Mes évaluations** et peut la
   contester ; la version **définitive** ne change plus.

![Liste des évaluations](../captures/fr/13-evaluations.png)

![Fiche d'évaluation](../captures/fr/13-evaluation.png)

---

## 14. Discipline et distinctions

Menu **Gestion RH → Discipline et distinctions**. Données sensibles : chaque consultation est journalisée.

- **Dossiers disciplinaires** : dans une **procédure**, l'agent est entendu (**audition**), puis
  vient la **délibération** avant toute sanction. L'avertissement et l'observation peuvent être
  décidés directement. Les types de sanction viennent de la liste « Types de sanction » des paramètres.
- **Distinctions** : décorations, félicitations ; les types viennent de la liste « Types de distinction ».

![Dossiers disciplinaires](../captures/fr/14-discipline.png)

![Distinctions](../captures/fr/14-distinctions.png)

---

## 15. Missions

Menu **Gestion RH → Missions**.

Un **ordre de mission** passe par : préparation (objet, destination, dates, financement) →
ajout des **participants** (rôle, indemnité journalière) → soumission → validation (circuit
paramétré ou titulaire du droit de validation) → départ → retour → **rapport** → clôture.
Le demandeur et les participants ne valident jamais leur propre mission ; un agent ne peut pas être
engagé sur deux missions à la fois, ni en mission pendant un congé accordé. Les jours de mission
apparaissent automatiquement dans les présences (« en mission »).

![Ordres de mission](../captures/fr/15-missions.png)

La fiche de la mission montre les participants, leurs indemnités et dépenses, les rapports, le
circuit de validation et propose l'**ordre de mission imprimable**.

![Fiche d'une mission](../captures/fr/15-mission.png)

Dans **Mes missions**, l'agent retrouve ses missions et **dépose son rapport**.

![Mes missions](../captures/fr/15-mes-missions.png)

---

## 16. Retraite et départs

Menu **Gestion RH → Retraite et départ**.

- **Prévisions de retraite** : agents atteignant l'âge limite fixé par l'institution sur l'horizon
  choisi. Tant que l'âge limite n'est pas paramétré, aucune prévision n'est calculée (cas de la
  capture : la règle officielle n'est volontairement pas pré-remplie).
- **Départs** : démission, fin de contrat, licenciement, retraite, décès, mutation hors
  institution. À la validation, le départ prend effet à sa date (statut « sorti », affectation,
  grade et contrat clôturés) ; un départ à date future est appliqué automatiquement le jour venu.
  Viennent ensuite le solde de tout compte, le certificat de travail et l'archivage.

![Prévisions de retraite](../captures/fr/16-departs-previsions.png)

![Départs](../captures/fr/16-departs.png)

---

## 17. Tableaux de bord et rapports

Menu **Pilotage → Tableaux de bord et rapports**.

- **Tableau de bord** : indicateurs clés calculés en temps réel (effectif, femmes, postes
  vacants, congés et missions à valider, pièces manquantes…).
- **Effectifs** : répartition par unité, province, catégorie, type de contrat, sexe, statut, et pyramide des âges.
- **Postes**, **Présences** et **Départs** : rapports dédiés.
- **Exports** : fichiers CSV téléchargeables pendant 15 minutes ; chaque export est inscrit au
  registre et au journal d'audit. La liste nominative du personnel exige un motif.

![Tableau de bord RH](../captures/fr/17-rapports.png)

![Effectifs](../captures/fr/17-effectifs.png)

![Départs à la retraite prévus](../captures/fr/17-retraites.png)

![Exports](../captures/fr/17-exports.png)

---

## 18. Audit et synchronisation (Edge)

Menu **Administration → Audit et synchronisation**.

- **Journal d'audit** : toutes les opérations de l'institution (modifications, consultations et
  exports de données sensibles, connexions, synchronisations), filtrables par action, objet,
  origine et période. Le journal est en ajout seul et sa consultation y est elle-même inscrite.
- **Serveurs Edge** : serveurs installés sur les sites qui collectent les pointages des terminaux
  même sans Internet et les transmettent au Cloud. Un serveur reste « en préparation » jusqu'à sa
  première synchronisation ; sa clé d'accès est générée depuis sa fiche.
- **Lots de synchronisation** : chaque envoi d'un serveur Edge, traité une seule fois même s'il est renvoyé.

![Journal d'audit](../captures/fr/18-journal-audit.png)

![Serveurs Edge](../captures/fr/18-edge.png)

---

## 19. Paramètres

Menu **Administration → Paramètres**.

- **Paramètres** : valeurs propres à l'institution, regroupées par module (âge limite de
  retraite, tolérance de retard, heures par défaut, pointage Web, report maximal de congés,
  niveaux de validation de la paie, alerte de fin de contrat, devise des indemnités de mission…).
  Ils sont **versionnés dans le temps** : une nouvelle valeur s'applique à partir de sa date et
  l'ancienne reste dans l'historique. Aucune valeur officielle n'est pré-remplie.
- **Listes de valeurs** : listes bilingues utilisées dans les formulaires (situations
  administratives, types de sanction, de distinction…). Les valeurs nationales sont communes et
  non modifiables ici.
- **Circuits de validation** et **Étapes des circuits** : voir la [section 8](#circuits-de-validation).

![Paramètres](../captures/fr/19-parametres.png)

![Listes de valeurs](../captures/fr/19-listes-valeurs.png)

---

## 20. Annexe : comptes de démonstration et rôles

En installation locale (`APP_ENV=local`), les comptes suivants existent ; mot de passe :
`DEMO_PASSWORD` de `backend/.env`, ou `Sigrh-Demo-2026!` par défaut.

| Compte | Rôle | Remarque |
|---|---|---|
| `admin@sigrh.test` | Administrateur national | Toutes les institutions |
| `drh@insp.test` | Directeur RH | INSP et COUSP |
| `agent@cousp.test` | Agent | COUSP |

Les captures utilisent aussi des comptes d'exemple créés par les scripts de
[`docs/guide/outils`](../outils/README.md) : `dg@insp.test` (Directeur général),
`paie@insp.test` (Gestionnaire de paie), `adjoint@insp.test` (second Directeur RH, pour les
validations « par une autre personne »), `chef.epi@insp.test` (Chef de service) et
`agent@insp.test` (agent rattaché au dossier INSP-0005).

**Principe des quatre yeux.** Dans SIGRH, l'auteur d'une opération sensible (contrat, acte de
carrière, règle de paie, élément individuel, correction de présence, besoin de recrutement,
paie…) ne la valide jamais lui-même : une seconde personne habilitée doit intervenir.
