# CAHIER DES CHARGES FONCTIONNEL ET TECHNIQUE

## Application de Gestion des Ressources Humaines (GRH)

Projet destiné aux établissements et organisations publiques du secteur de la santé en République Démocratique du Congo (RDC)

[تنظيم بيانات الموظفين والأقسام مع Passmh](https://images.openai.com/static-rsc-4/fIjMat0PlA3HxIsoJbTtJ414gyHxl6BcRU2r_oXWjHccv8KfMdh8Wraof_xHBv0HrfW6_QiccVbin61iEh8nq-wSJXvz38mGYgf6SiM1t0FWN9khp_G0bWleX_ATbDRTF6ceNfCpWAeEp8Erl6gmPMwFZmqGz3SwrCUB2cFs4OY?purpose=inline)

[passmh.com](https://passmh.com/blogs/employee-data-and-departments-passmh?utm_source=chatgpt.com)

## 1. Présentation générale du projet

### 1.1. Intitulé du projet

Système Intégré de Gestion des Ressources Humaines (SIGRH)

Il s'agit d'une application informatique destinée à centraliser, automatiser et sécuriser la gestion administrative et opérationnelle du personnel des structures publiques de santé telles que :

- INSP : Institut National de Santé Publique.
- COUSP : Centre des Opérations d'Urgence de Santé Publique.
- Directions et services du ministère de la Santé.
- Divisions provinciales de la santé.
- Hôpitaux et établissements publics de santé.
- Programmes et projets de santé publique.

### 1.2. Contexte et justification

La gestion des ressources humaines dans les institutions publiques de santé implique plusieurs activités :

- Gestion des dossiers administratifs des agents.
- Suivi des affectations et mutations.
- Gestion des contrats et statuts.
- Suivi des présences et absences.
- Gestion des congés et permissions.
- Suivi des formations et compétences.
- Évaluation des performances.
- Gestion des rémunérations et avantages.
- Suivi des missions professionnelles.
- Production des rapports administratifs.

Lorsque ces informations sont conservées dans des fichiers Excel, des documents papier ou plusieurs applications indépendantes, cela entraîne des difficultés de suivi, des risques de perte de données et un manque de visibilité sur les effectifs.

Le SIGRH vise donc à mettre en place une plateforme centralisée permettant aux responsables des ressources humaines et aux autorités administratives de disposer d'une vision fiable et actualisée du personnel.

### 1.3. Objectif général

Développer une plateforme numérique intégrée permettant d'assurer la gestion complète du cycle de vie professionnel d'un agent, depuis son recrutement jusqu'à son départ ou sa mise à la retraite.

### 1.4. Objectifs spécifiques

1. Digitaliser les dossiers administratifs des agents.
2. Centraliser les informations du personnel.
3. Automatiser les procédures administratives.
4. Améliorer le suivi des présences et absences.
5. Assurer la traçabilité des affectations et mutations.
6. Faciliter la gestion des congés.
7. Suivre les formations et les compétences.
8. Évaluer les performances des agents.
9. Améliorer la planification des effectifs.
10. Produire des statistiques et rapports décisionnels.

# 2. Périmètre fonctionnel de l'application

L'application sera composée de plusieurs modules interconnectés.

Architecture fonctionnelle générale

SIGRH – Plateforme centrale

Gestion intégrée des ressources humaines

Administration

Paramètres et utilisateurs

Personnel

Dossiers des agents

Organisation

Directions et services

Recrutement

Candidatures et sélection

Carrières

Affectations et mutations

Présences

Pointage et absences

Congés

Demandes et validations

Formations

Compétences et certifications

Évaluations

Performance et objectifs

Rémunérations

Salaires et indemnités

Missions

Ordres de mission

Reporting

Statistiques et tableaux de bord

Base de données centrale – PostgreSQL

Sécurité, audit, documents et sauvegardes

## 3. Description détaillée des modules

### M01 – Administration générale

Ce module permet de configurer l'application et de gérer les différents utilisateurs.

Fonctionnalités :

- Création et modification des comptes utilisateurs.
- Gestion des rôles et permissions.
- Gestion des profils.
- Configuration des paramètres généraux.
- Gestion des institutions.
- Gestion des directions et services.
- Gestion des sites et représentations provinciales.
- Configuration des notifications.
- Historique des connexions.
- Journalisation des opérations.

Exemples de profils :

| Profil                        | Responsabilité                         |
| ----------------------------- | -------------------------------------- |
| Administrateur national       | Administration globale                 |
| Administrateur institutionnel | Gestion d'une institution              |
| Directeur général             | Supervision générale                   |
| Directeur RH                  | Pilotage des ressources humaines       |
| Gestionnaire RH               | Gestion administrative                 |
| Chef de service               | Gestion de son équipe                  |
| Agent                         | Consultation de son dossier            |
| Auditeur                      | Consultation des historiques autorisés |

### M02 – Gestion du personnel

C'est le module central de l'application.

Chaque agent doit disposer d'un dossier individuel informatisé.

Informations personnelles :

- Matricule de l'agent.
- Nom et postnom.
- Prénom.
- Sexe.
- Date et lieu de naissance.
- Nationalité.
- Adresse.
- Téléphone.
- Adresse électronique.
- Personne à contacter en cas d'urgence.

Informations administratives :

- Numéro matricule administratif.
- Numéro de carte de service.
- Date d'engagement.
- Type de contrat ou statut.
- Grade.
- Catégorie professionnelle.
- Fonction.
- Direction.
- Service.
- Site d'affectation.
- Supérieur hiérarchique.
- Situation administrative.

Documents à joindre :

- Curriculum vitae.
- Carte d'identité ou pièce officielle.
- Diplômes.
- Attestations.
- Contrat ou acte d'engagement.
- Acte de nomination.
- Décision d'affectation.
- Photo de l'agent.
- Autres documents administratifs.

Le système doit permettre de consulter, télécharger, renouveler et archiver les documents.

### M03 – Gestion organisationnelle

Ce module permet de représenter la structure administrative de l'institution.

Fonctionnalités :

- Création des directions.
- Création des divisions.
- Création des départements.
- Création des services.
- Création des bureaux.
- Gestion des sites.
- Définition des responsables.
- Définition des liens hiérarchiques.
- Gestion de l'organigramme.

Exemple d'organisation :

Direction Générale

Direction RH

Gestion du personnel

Direction Technique

Services techniques

### M04 – Recrutement et intégration

Ce module couvre le processus de recrutement.

Fonctionnalités :

- Publication des offres d'emploi.
- Définition des postes à pourvoir.
- Enregistrement des candidatures.
- Gestion des CV.
- Présélection des candidats.
- Organisation des tests.
- Organisation des entretiens.
- Évaluation des candidats.
- Classement des candidats.
- Validation du recrutement.
- Création automatique du dossier agent.
- Génération de la fiche d'engagement.

Workflow proposé :

1. Identification du besoin en personnel.
2. Validation du poste à pourvoir.
3. Publication de l'offre.
4. Réception des candidatures.
5. Présélection et évaluation.
6. Validation du candidat retenu.
7. Engagement et intégration.

### M05 – Gestion des contrats et carrières

Fonctionnalités :

- Gestion des contrats.
- Suivi des dates de début et de fin.
- Renouvellement des contrats.
- Gestion des nominations.
- Gestion des promotions.
- Gestion des grades.
- Gestion des changements de fonction.
- Gestion des mutations.
- Gestion des affectations.
- Historique de carrière.
- Gestion des départs.
- Gestion des mises à la retraite.

Le système doit conserver l'historique complet de la carrière de chaque agent.

### M06 – Gestion des présences et pointage

[Radix System | Door Access & Attendance Systems](https://images.openai.com/static-rsc-4/QygavhZYWyboRF7IH7xSFP423_y8wuRKQfK2ZWDDApZREmOBmdhZzfX1ldtn6WmV6PZcTXb8ALR0BrWknh2_g9WKLyaau4dyDKPLJ88-60PNW2Kz3Q80r3o7Y7LtlVeYMS9e_fCr3GZgLxBCqq7qU8dAoFErvKttaaHH8g5AOns?purpose=inline)

[radixsystech.com](https://www.radixsystech.com/daas.html?utm_source=chatgpt.com)

Ce module assure le suivi de la présence du personnel.

Fonctionnalités :

- Enregistrement des heures d'arrivée.
- Enregistrement des heures de départ.
- Gestion des retards.
- Gestion des absences.
- Gestion des sorties autorisées.
- Gestion des horaires de travail.
- Gestion des équipes et rotations.
- Gestion des permanences.
- Gestion des gardes.
- Rapports journaliers et mensuels.
- Calcul des taux de présence.

Intégrations possibles :

- Pointeuse biométrique.
- Lecteur d'empreintes digitales.
- Reconnaissance faciale.
- Badge RFID.
- Carte NFC.
- Pointage via application Web.

Pour les structures comme le COUSP, le système doit également prendre en charge les équipes de garde, les permanences et les rotations opérationnelles.

### M07 – Gestion des congés et permissions

Fonctionnalités :

- Demande de congé annuel.
- Congé de circonstance.
- Congé de maternité ou de paternité selon les règles applicables.
- Permission exceptionnelle.
- Autorisation d'absence.
- Consultation du solde de congés.
- Validation hiérarchique.
- Validation RH.
- Génération d'une décision ou autorisation.
- Historique des congés.

Workflow :

Agent : demande de congé

Chef de service : avis

Direction RH : contrôle

Autorité compétente : décision

Congé approuvé ou rejeté

### M08 – Gestion des formations et compétences

Particulièrement important pour les institutions de santé publique.

Fonctionnalités :

- Enregistrement des formations suivies.
- Planification des formations.
- Gestion des formateurs.
- Gestion des participants.
- Gestion des certifications.
- Gestion des attestations.
- Suivi des compétences.
- Identification des besoins en formation.
- Évaluation des formations.
- Historique de formation de chaque agent.

Exemples de domaines :

- Épidémiologie.
- Surveillance épidémiologique.
- Gestion des urgences sanitaires.
- Prévention et contrôle des infections.
- Santé publique.
- Laboratoire.
- Gestion des données sanitaires.
- Informatique et cybersécurité.
- Gestion logistique sanitaire.

### M09 – Évaluation des performances

Fonctionnalités :

- Définition des objectifs individuels.
- Définition des objectifs collectifs.
- Évaluation périodique.
- Évaluation par le supérieur hiérarchique.
- Autoévaluation.
- Évaluation des compétences.
- Commentaires et observations.
- Attribution d'une note.
- Génération de rapports.
- Historique des évaluations.

Exemples d'indicateurs :

| Indicateur    | Mesure               |
| ------------- | -------------------- |
| Ponctualité   | Respect des horaires |
| Productivité  | Objectifs atteints   |
| Discipline    | Respect des règles   |
| Compétences   | Maîtrise du poste    |
| Collaboration | Travail en équipe    |
| Performance   | Résultats obtenus    |

### M10 – Gestion de la rémunération et des avantages

Fonctionnalités :

- Gestion des grilles salariales.
- Gestion des rémunérations de base.
- Gestion des primes.
- Gestion des indemnités.
- Gestion des allocations.
- Gestion des retenues.
- Gestion des avances.
- Génération des états de rémunération.
- Édition des bulletins.
- Historique des paiements.
- Export des états de paie.

Important : ce module doit pouvoir fonctionner avec les règles de rémunération applicables à l'institution et, si nécessaire, communiquer avec le système de paie officiel. Les règles statutaires, fiscales et budgétaires devront être validées avant son développement.

### M11 – Gestion des missions et déplacements

Fonctionnalités :

- Création des ordres de mission.
- Désignation des agents concernés.
- Destination.
- Motif de la mission.
- Date de départ et de retour.
- Gestion des frais de mission.
- Gestion des avances.
- Validation hiérarchique.
- Génération des ordres de mission.
- Rapport de mission.
- Justification des dépenses.

Exemple : mission d'un agent INSP dans une province pour une activité de surveillance épidémiologique.

### M12 – Gestion des sanctions et récompenses

Fonctionnalités :

- Enregistrement des avertissements.
- Gestion des observations disciplinaires.
- Suivi des procédures disciplinaires.
- Gestion des sanctions autorisées.
- Gestion des distinctions.
- Gestion des félicitations.
- Archivage des décisions.
- Historique disciplinaire avec accès strictement contrôlé.

### M13 – Gestion des départs et retraites

Fonctionnalités :

- Démission.
- Fin de contrat.
- Licenciement selon les règles applicables.
- Mise à la retraite.
- Décès.
- Transfert définitif.
- Calcul des droits selon les règles validées.
- Établissement du décompte final si applicable.
- Archivage du dossier.
- Génération des documents de sortie.

### M14 – Reporting et tableaux de bord

[Workforce Analytics Product Tour | Oracle United Arab Emirates](https://images.openai.com/static-rsc-4/d8gAAwiCmoLZPN7tV638Qc3qwAr1cgoVzPniY3Vep_3cJQ80E3QdUTLxoZSzm3AGRShmqMqRX8sTYL0eOFf-Twp6zU-cTvZ3taw1EVCkHeoPS-ro3Q1dCjbEhHofLhGNTZGtpuiupWmByA82aE45fYpN2dSkumfX-kfD_A78Nkk?purpose=inline)

[oracle.com](https://www.oracle.com/ae/fusion-ai-data-platform/hcm-analytics/workforce-analytics-product-tour/?utm_source=chatgpt.com)

Ce module permet aux responsables de prendre des décisions sur base des données.

Indicateurs principaux :

- Effectif total.
- Effectif par direction.
- Effectif par province.
- Effectif par catégorie professionnelle.
- Effectif par statut.
- Nombre d'agents actifs.
- Nombre d'agents en congé.
- Nombre d'agents en mission.
- Taux d'absentéisme.
- Taux de ponctualité.
- Nombre de recrutements.
- Nombre de départs.
- Répartition hommes/femmes.
- Pyramide des âges.
- Répartition des compétences.
- Départs à la retraite prévisionnels.

### M15 – Gestion documentaire et archivage

Fonctionnalités :

- Stockage des documents.
- Classement par agent.
- Classement par catégorie.
- Gestion des versions.
- Recherche documentaire.
- Téléchargement.
- Archivage électronique.
- Gestion des dates d'expiration.
- Alertes sur les documents manquants.
- Contrôle des accès aux documents.

# 4. Portail personnel de l'agent

L'application devra disposer d'un espace personnel permettant à chaque agent d'accéder à ses informations.

[Portal Pracowniczy Comarch | Zarządzanie personelem w nowoczesny sposób](https://images.openai.com/static-rsc-4/LZLqVy3Ygz493BShhC-NuUxqoXsx6MDM0z0xlUQVCYLcLQYhD7A7qyTKEux1WQeZ4Wr_--h3bWrm5Rkm1vw-7PixvaBjUs8x7JbIUCv-LFyC0Cy5DK96pKFso4J4PBXd3wvcV4C2s986YpZJc36FcbulosQHJYWDEYUlJL2D3TA?purpose=inline)

[comarch.pl](https://www.comarch.pl/administracja-publiczna/produkty/portal-pracowniczy/?utm_source=chatgpt.com)

Chaque agent pourra :

- Consulter son profil.
- Consulter son matricule.
- Télécharger certains documents autorisés.
- Consulter son historique professionnel.
- Introduire une demande de congé.
- Demander une permission.
- Consulter ses présences.
- Consulter ses formations.
- Consulter ses évaluations.
- Consulter ses fiches de rémunération, si le module est activé.
- Recevoir des notifications.
- Suivre l'état de ses demandes.

# 5. Règles de gestion métier

Les règles suivantes constituent une première base à faire valider par les responsables RH et les autorités administratives.

| Code  | Règle                                                                                               |
| ----- | --------------------------------------------------------------------------------------------------- |
| RG001 | Chaque agent possède un identifiant unique.                                                         |
| RG002 | Chaque agent est rattaché à une organisation.                                                       |
| RG003 | Chaque agent possède une situation administrative.                                                  |
| RG004 | Toute affectation doit être historisée.                                                             |
| RG005 | Une mutation doit être validée par une autorité compétente.                                         |
| RG006 | Une demande de congé doit suivre un circuit de validation.                                          |
| RG007 | Un agent ne peut pas être simultanément déclaré présent et absent sur la même période incompatible. |
| RG008 | Les opérations RH sensibles doivent être auditées.                                                  |
| RG009 | Les dossiers clôturés doivent rester consultables selon les droits autorisés.                       |
| RG010 | Les données personnelles ne doivent être accessibles qu'aux personnes habilitées.                   |
| RG011 | Les modifications importantes doivent conserver leur historique.                                    |
| RG012 | Les rémunérations doivent être calculées selon les règles institutionnelles applicables.            |

# 6. Architecture technique proposée

Compte tenu du caractère institutionnel et de la possibilité d'étendre la solution à plusieurs structures publiques de santé, je recommande une architecture modulaire multi-organisations.

Architecture technique du SIGRH

Frontend Web

# Next.js

Interface RH • Portail agent • Administration

API REST sécurisée /api/v1

Backend

# Laravel

Authentification • Règles métier • Workflows • API

PostgreSQL

Données RH

MinIO / S3

Documents

Redis

Cache et files d'attente

Docker

Déploiement

### Technologies recommandées

| Composant          | Technologie               |
| ------------------ | ------------------------- |
| Frontend           | Next.js                   |
| Backend            | Laravel                   |
| Langage backend    | PHP                       |
| Base de données    | PostgreSQL                |
| Cache              | Redis                     |
| Stockage documents | MinIO / S3                |
| API                | REST                      |
| Authentification   | Laravel Sanctum ou OAuth2 |
| Conteneurisation   | Docker                    |
| Serveur Web        | Nginx                     |
| Rapports           | PDF / Excel               |
| Versionnement      | Git                       |

### Architecture multi-organisations

La plateforme pourra gérer plusieurs institutions :

- INSP.
- COUSP.
- Autres structures publiques de santé.

Chaque organisation disposera de ses propres agents, directions, services, utilisateurs, documents et paramètres.

Je recommande une base de données partagée avec une isolation logique par `organization_id`, complétée par des politiques d'autorisation et, lorsque pertinent, des mécanismes de sécurité au niveau PostgreSQL.

# 7. Modèle conceptuel de données préliminaire

Voici les principales entités nécessaires.

| Entité               | Description                  |
| -------------------- | ---------------------------- |
| organizations        | Institutions                 |
| provinces            | Provinces                    |
| sites                | Sites institutionnels        |
| departments          | Directions et services       |
| positions            | Postes et fonctions          |
| employees            | Dossiers des agents          |
| employee_contacts    | Contacts                     |
| employee_documents   | Documents des agents         |
| employment_contracts | Contrats                     |
| employee_assignments | Affectations                 |
| career_events        | Événements de carrière       |
| recruitment_offers   | Offres d'emploi              |
| candidates           | Candidats                    |
| applications         | Candidatures                 |
| attendance_records   | Présences                    |
| work_schedules       | Horaires                     |
| leave_requests       | Demandes de congé            |
| leave_balances       | Soldes de congés             |
| training_sessions    | Formations                   |
| employee_trainings   | Participation aux formations |
| performance_reviews  | Évaluations                  |
| payroll_records      | Données de rémunération      |
| allowances           | Primes et indemnités         |
| missions             | Missions                     |
| disciplinary_records | Dossiers disciplinaires      |
| notifications        | Notifications                |
| users                | Comptes utilisateurs         |
| roles                | Rôles                        |
| permissions          | Permissions                  |
| audit_logs           | Historique des opérations    |

Relation fondamentale :

- Une organisation possède plusieurs sites.
- Une organisation possède plusieurs directions.
- Une direction possède plusieurs services.
- Un service comprend plusieurs agents.
- Un agent peut avoir plusieurs contrats successifs.
- Un agent peut avoir plusieurs affectations historiques.
- Un agent peut effectuer plusieurs formations.
- Un agent peut soumettre plusieurs demandes de congé.
- Un agent peut participer à plusieurs missions.
- Un agent peut avoir plusieurs évaluations.

Le modèle devra distinguer l'affectation actuelle de l'historique des affectations afin de ne jamais perdre les anciennes informations.

# 8. Sécurité et protection des données

Compte tenu de la sensibilité des dossiers administratifs, la sécurité doit être intégrée dès la conception.

Exigences :

1. Authentification sécurisée.
2. Gestion des rôles et permissions.
3. Authentification multifacteur pour les comptes sensibles.
4. Chiffrement des communications HTTPS.
5. Protection des documents administratifs.
6. Isolation des données entre institutions.
7. Journalisation des consultations et modifications sensibles.
8. Sauvegardes automatiques.
9. Politique de conservation des données.
10. Gestion des sessions et déconnexion automatique.
11. Contrôle des exports de données.
12. Procédures de restauration après incident.

Les informations disciplinaires, les rémunérations et les données personnelles sensibles devront avoir des permissions spécifiques.

# 9. Exigences non fonctionnelles

| Critère          | Exigence proposée                                                     |
| ---------------- | --------------------------------------------------------------------- |
| Disponibilité    | Cible initiale de 99,9 %                                              |
| Performance      | Réponse API P95 inférieure à 2 secondes pour les opérations courantes |
| Sécurité         | Contrôle d'accès strict                                               |
| Évolutivité      | Ajout de nouvelles institutions                                       |
| Compatibilité    | Chrome, Edge, Firefox                                                 |
| Responsive       | Ordinateur, tablette et smartphone                                    |
| Sauvegarde       | Automatique et vérifiée                                               |
| Traçabilité      | Audit des opérations sensibles                                        |
| Interopérabilité | API pour systèmes externes                                            |
| Langue           | Français au lancement                                                 |

# 10. Profils utilisateurs et droits d'accès

| Fonction                | Consulter       | Créer    | Modifier                | Valider            |
| ----------------------- | --------------- | -------- | ----------------------- | ------------------ |
| Administrateur national | Oui             | Oui      | Oui                     | Selon habilitation |
| Directeur général       | Oui             | Non      | Non                     | Oui                |
| Directeur RH            | Oui             | Oui      | Oui                     | Oui                |
| Gestionnaire RH         | Oui             | Oui      | Oui                     | Selon délégation   |
| Chef de service         | Équipe          | Non      | Non                     | Avis hiérarchique  |
| Agent                   | Son dossier     | Demandes | Informations autorisées | Non                |
| Auditeur                | Selon périmètre | Non      | Non                     | Non                |

Les permissions doivent être configurables et non figées uniquement dans le code.

# 11. Livrables attendus

Le prestataire ou l'équipe de développement devra fournir :

1. Cahier des charges validé.
2. Spécifications fonctionnelles détaillées.
3. Modèle conceptuel de données (MCD).
4. Modèle logique de données (MLD).
5. Modèle physique de données (MPD).
6. Dictionnaire de données.
7. Maquettes UI/UX.
8. Architecture technique.
9. API documentée.
10. Application Web.
11. Interface d'administration.
12. Portail personnel des agents.
13. Documentation technique.
14. Manuel utilisateur.
15. Plan de tests et rapport de recette.
16. Procédure de déploiement et de sauvegarde.

# 12. Planning indicatif de réalisation

Pour une première version complète, voici un découpage envisageable.

| Phase | Travaux                             | Durée indicative |
| ----- | ----------------------------------- | ---------------- |
| 1     | Analyse et validation métier        | 2 semaines       |
| 2     | Conception fonctionnelle et UML     | 2 semaines       |
| 3     | MCD, MLD, MPD et base de données    | 2 semaines       |
| 4     | Socle technique et authentification | 2 semaines       |
| 5     | Personnel et organisation           | 4 semaines       |
| 6     | Contrats et carrières               | 3 semaines       |
| 7     | Présences et congés                 | 3 semaines       |
| 8     | Formations et évaluations           | 3 semaines       |
| 9     | Missions et rémunérations           | 3 semaines       |
| 10    | Reporting et documents              | 2 semaines       |
| 11    | Tests et sécurisation               | 2 semaines       |
| 12    | Déploiement et formation            | 2 semaines       |
|       | Total indicatif                     | 30 semaines      |

Cette estimation suppose une équipe de développement dédiée et une disponibilité suffisante des responsables métiers. Le module de paie peut nécessiter une phase supplémentaire selon sa complexité réglementaire.

# 13. Évolutions stratégiques recommandées

Pour une organisation de santé publique comme l'INSP ou le COUSP, je recommande de ne pas limiter l'application à une simple gestion administrative des agents.

Il serait intéressant de prévoir trois capacités supplémentaires.

[WHO strengthens coordination for public health emergency operations in the Western Pacific](https://images.openai.com/static-rsc-4/nrx9t-lWFQA91cuqyYl0jgdq3N3BCmUn1BUUqKAjuagIstSnmwKSpWiF3JHVMdLUbxsmMMl9Jz__KVs0mZyG7eikkU05Fn096P3A1TDIr-Jaaruy9knmMzfTEgKWMedH1HEZ8qvHNKDyIz1hmdfDrrkoI7eVtKrbq_pB3_W-CSc?purpose=inline)

A. Gestion des équipes d'urgence sanitaire

Affectation des agents aux cellules d'urgence, gestion des rotations, permanences, disponibilités et mobilisation rapide des ressources humaines.

[Pointeuse Zkteco IN01-A | SARL CECi](https://images.openai.com/static-rsc-4/N6sarDqs4XIMXlfsMQQApF9JA1HlUF7mmv5TMIu-_4x-KpuafejohC5HyI4MAgwO0jRHoLAJyYYyuIw0tOs0ETOXZipzUP6I0oxYINkNwrCDrXnOeJpIPkvQWJwdLyW14rrhbxAallXggOcfCRqgJ2RcJZp9awR3jTT0d5C3_Dc?purpose=inline)

B. Interconnexion biométrique

Connexion aux pointeuses pour automatiser le suivi des présences, notamment dans les différents sites.

[Workforce Planning Software | OneStream](https://images.openai.com/static-rsc-4/O61FEAhVTbqiR_JA3laiBU1Ju_rAGldadcHMjk3N2AKdKppv8Hi-58tXIOulS6IiQ4jMAaCm4Fs_HXiZMMaU_rf3CeKrGki5l_7g3t9JY2qxwxS-0gnDe-zN-Xmm05CUZ2NraFvCvRyEXgVJCyMbWuxak2i9bqD2d_L_MKatIqk?purpose=inline)

C. Planification stratégique des effectifs

Identifier les besoins en personnel, les postes vacants, les compétences disponibles et les besoins de recrutement par province.

# 14. Ma recommandation : concevoir une véritable plateforme institutionnelle

Je recommande de développer le SIGRH comme une plateforme modulaire, multi-organisations et évolutive, plutôt que comme une simple application de gestion des employés.

Elle pourra ensuite accueillir plusieurs institutions sans devoir reconstruire le système.

Architecture fonctionnelle cible :

- Un noyau commun de gestion RH.
- Des paramètres spécifiques par institution.
- Une gestion hiérarchique nationale, provinciale et locale.
- Un portail personnel pour chaque agent.
- Des workflows de validation configurables.
- Des tableaux de bord décisionnels.
- Des API pour les intégrations futures.

## 15. Décisions à prendre avant de passer à la conception technique

J'aimerais maintenant fixer quelques choix structurants pour éviter de concevoir une application qui ne correspondrait pas à la réalité administrative de l'INSP et du COUSP.

Paramètres de conception du SIGRH

1\. Périmètre institutionnel

Une seule institution (INSP ou COUSP)

Plusieurs institutions (INSP, COUSP et autres)

2\. Gestion de la paie

Intégrée : calcul et gestion complète de la paie

Partielle : primes, indemnités et états de rémunération

Externe : connexion à un système de paie existant

3\. Gestion des présences

Manuelle : saisie par les responsables

Automatisée : pointeuses biométriques

Hybride : biométrie et saisie manuelle

4\. Hébergement

Cloud

Serveur local institutionnel

Hybride : Cloud et serveurs locaux

5\. Plateforme

Application Web

Web et application mobile

6\. Niveau de conception

Standard : gestion administrative du personnel

Professionnel : workflows et reporting avancé

Enterprise : plateforme institutionnelle nationale

Valider mes choix et poursuivre la conception

Étape suivante : après validation de ces choix, nous pourrons élaborer le MCD complet, le dictionnaire de données, les diagrammes UML et l'architecture technique détaillée du SIGRH.


# SIGRH – Cahier des charges mis à jour et conception technique détaillée



Décisions architecturales retenues

Niveau Enterprise



Le SIGRH sera conçu comme une plateforme institutionnelle de gestion intégrée des ressources humaines, destinée à plusieurs organisations publiques du secteur de la santé en RDC, notamment l'INSP, le COUSP et d'autres institutions qui pourront être intégrées ultérieurement.

Tes six décisions sont désormais les paramètres de référence de la conception.

## 1. Synthèse des décisions validées

| Élément                  | Décision retenue                       |
| ------------------------ | -------------------------------------- |
| Périmètre institutionnel | Multi-organisations                    |
| Gestion de la paie       | Intégrée                               |
| Gestion des présences    | Hybride : biométrie et saisie manuelle |
| Hébergement              | Hybride : Cloud et serveurs locaux     |
| Plateforme               | Application Web                        |
| Niveau                   | Enterprise                             |

### 1.1. Conséquences sur l'architecture

Ces choix impliquent plusieurs orientations importantes :

1. Multi-organisations : une même plateforme gère plusieurs institutions, mais chacune conserve ses propres agents, structures, paramètres, règles RH et données financières.
2. Paie intégrée : le système ne se limite pas à enregistrer les salaires. Il doit gérer les éléments de rémunération, les périodes de paie, les calculs, les validations, les bulletins et les états de paiement.
3. Présences hybrides : les pointages peuvent provenir de terminaux biométriques ou être enregistrés manuellement par des utilisateurs autorisés.
4. Hébergement hybride : les opérations centrales sont administrées dans le Cloud, tandis que des serveurs locaux assurent certaines fonctions lorsque la connexion Internet est indisponible.
5. Web : les utilisateurs accèdent à la plateforme depuis un navigateur, sans installation obligatoire d'une application mobile.
6. Enterprise : la solution doit intégrer sécurité avancée, audit, disponibilité, évolutivité, supervision et gouvernance des données.

Principe architectural fondamental

SIGRH – Plateforme nationale

Gestion centralisée et gouvernance multi-institutions

INSP

Personnel, paie, présences, structures et documents propres

COUSP

Personnel, paie, gardes, permanences et opérations propres

Autres institutions

Intégration progressive avec leurs propres paramètres

Base de données partagée, séparation logique et contrôle strict des accès par organisation.

# 2. Vision fonctionnelle actualisée

Le SIGRH couvrira l'ensemble du cycle de vie professionnel d'un agent :

1. Planification des effectifs – identification des besoins en personnel et postes disponibles.
2. Recrutement – candidatures, sélection et intégration.
3. Engagement – création du dossier administratif et contrat ou acte d'engagement.
4. Gestion administrative – situation, grade, fonction, affectation et documents.
5. Gestion du temps – horaires, pointages, gardes, permanences et absences.
6. Gestion de carrière – mutations, promotions, nominations et formations.
7. Gestion financière RH – éléments de rémunération, calcul de paie et bulletins.
8. Évaluation et discipline – performances, objectifs et dossiers disciplinaires.
9. Départ – fin de contrat, retraite, décompte et archivage.

## 2.1. Modules fonctionnels définitifs

Je recommande de structurer le système en 18 modules métier.

| Code | Module                     | Fonction principale                         |
| ---- | -------------------------- | ------------------------------------------- |
| M01  | Administration             | Paramètres, utilisateurs et droits          |
| M02  | Organisations              | Institutions, directions, services et sites |
| M03  | Personnel                  | Dossiers administratifs des agents          |
| M04  | Recrutement                | Candidatures et sélection                   |
| M05  | Contrats et statuts        | Engagements et situations administratives   |
| M06  | Carrières                  | Affectations, mutations et promotions       |
| M07  | Présences et temps         | Pointages, horaires et absences             |
| M08  | Congés et permissions      | Demandes, soldes et validations             |
| M09  | Paie                       | Calcul et gestion des rémunérations         |
| M10  | Avantages sociaux          | Primes, indemnités et avantages             |
| M11  | Formations                 | Compétences et certifications               |
| M12  | Évaluations                | Objectifs et performances                   |
| M13  | Missions                   | Ordres de mission et déplacements           |
| M14  | Discipline et distinctions | Sanctions et récompenses                    |
| M15  | Retraite et départ         | Sortie et clôture des dossiers              |
| M16  | Documents                  | Archivage et gestion documentaire           |
| M17  | Reporting                  | Statistiques et tableaux de bord            |
| M18  | Audit et synchronisation   | Traçabilité, Edge et intégrations           |

La paie et les avantages sociaux sont séparés fonctionnellement, mais leurs données seront reliées. Cela permettra de gérer des éléments de rémunération récurrents ou exceptionnels sans mélanger les règles de calcul et les avantages accordés.

# 3. Architecture technique détaillée

## 3.1. Technologies recommandées

Je recommande de conserver une architecture composée de technologies modernes, robustes et adaptées à une application institutionnelle.

| Couche           | Technologie                  | Responsabilité                   |
| ---------------- | ---------------------------- | -------------------------------- |
| Frontend         | Next.js + TypeScript         | Interfaces Web                   |
| Backend          | Laravel                      | Logique métier et API            |
| Base de données  | PostgreSQL                   | Données institutionnelles        |
| Cache            | Redis                        | Cache et traitements asynchrones |
| Files d'attente  | Laravel Queues + Redis       | Paie, notifications, rapports    |
| Documents        | MinIO / S3                   | Stockage documentaire            |
| Serveur Web      | Nginx                        | Reverse proxy et HTTPS           |
| Conteneurisation | Docker                       | Déploiement des services         |
| Supervision      | Prometheus + Grafana         | Surveillance technique           |
| Journaux         | Loki ou solution centralisée | Collecte des logs                |
| Versionnement    | Git                          | Gestion du code source           |

Pourquoi Laravel et Next.js ?

- Laravel sera responsable de toutes les règles métier : calcul de paie, validation des congés, gestion des contrats, contrôle des droits et synchronisation.
- Next.js sera responsable de l'expérience utilisateur : tableaux de bord, formulaires, espace personnel, interface RH et interface administrative.
- PostgreSQL sera la source de référence des données institutionnelles.

Il est préférable de commencer avec un monolithe modulaire Laravel, plutôt que de disperser immédiatement l'application en microservices. Cette architecture facilite la maintenance, les transactions financières et la cohérence des données. Les modules pourront être extraits en services indépendants lorsque les besoins de charge ou d'intégration le justifieront.

## 3.2. Architecture logique

Couche présentation – Next.js

Portail agent • Portail RH • Administration • Direction • Paie

HTTPS / API REST /api/v1

Backend Laravel

Authentification • Autorisation • Validation • Workflows • Services métier

Personnel et carrières

Temps et présences

Paie et avantages

Congés et permissions

Recrutement et formation

Missions et évaluations

Documents et reporting

Audit et synchronisation

PostgreSQL

Données métier

MinIO

Documents

Redis

Cache et queues

Monitoring

Logs et métriques

## 3.3. Architecture multi-organisations

Le système doit permettre à plusieurs institutions de partager la même plateforme sans partager librement leurs informations.

Exemple :

| Ressource    | INSP               | COUSP              |
| ------------ | ------------------ | ------------------ |
| Agents       | Données propres    | Données propres    |
| Contrats     | Données propres    | Données propres    |
| Paie         | Paramètres propres | Paramètres propres |
| Directions   | Structure propre   | Structure propre   |
| Présences    | Données propres    | Données propres    |
| Utilisateurs | Périmètre autorisé | Périmètre autorisé |

### Règles techniques

Chaque table métier concernée devra comporter un champ :

```
organization_id UUID NOT NULL
```

Exemple simplifié :

```
CREATE TABLE employees (
    id UUID PRIMARY KEY,
    organization_id UUID NOT NULL,
    employee_number VARCHAR(50) NOT NULL,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    employment_status VARCHAR(30) NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),

    UNIQUE (organization_id, employee_number)
);
```

Il faudra compléter ce principe par :

- Des politiques de contrôle d'accès dans Laravel.
- Des politiques PostgreSQL Row Level Security (RLS) pour les données sensibles.
- Des clés étrangères cohérentes avec l'organisation.
- Des tests automatiques empêchant toute fuite interinstitutionnelle.
- Des rôles nationaux et institutionnels distincts.

Une institution ne doit jamais pouvoir consulter les dossiers d'une autre institution sans autorisation explicite et traçable.

## 3.4. Gestion des agents partagés entre institutions

Une difficulté particulière doit être anticipée : un même professionnel peut intervenir dans plusieurs structures.

Je recommande de distinguer :

- La personne : identité physique de l'individu.
- Le dossier agent : relation administrative entre cette personne et une institution.
- Le contrat : engagement dans une institution.
- L'affectation : fonction et service dans une institution.

Ainsi, une personne pourrait avoir un dossier INSP et un dossier COUSP distincts, si la situation administrative le permet.

Cette distinction évite de dupliquer inutilement les informations d'identité et permet de conserver les droits, contrats et rémunérations propres à chaque institution.

# 4. Conception technique détaillée des modules critiques

## 4.1. Gestion du personnel

Le dossier de l'agent doit être la référence centrale de l'application.

### Informations principales

| Groupe         | Informations                                  |
| -------------- | --------------------------------------------- |
| Identité       | Nom, postnom, prénom, date de naissance, sexe |
| Contact        | Téléphone, email, adresse                     |
| Identification | Matricule, pièce officielle                   |
| Administration | Statut, grade, catégorie, fonction            |
| Organisation   | Institution, direction, service, site         |
| Carrière       | Ancienneté, promotions, mutations             |
| Documents      | Diplômes, actes, contrats, attestations       |
| Situation      | Actif, suspendu, en congé, sorti              |

### Cycle de vie d'un agent

Candidat sélectionné

Agent engagé

Agent actif

Agent en congé ou mission

Agent muté ou promu

Agent retraité ou sorti

Les statuts devront être historisés. Un agent qui change de situation ne doit pas perdre son ancien historique.

## 4.2. Gestion intégrée de la paie

Module stratégique

La paie est l'un des modules les plus sensibles. Il faudra donc concevoir un moteur de calcul configurable, auditable et versionné.

### A. Composants de la rémunération

Le système devra distinguer :

| Type            | Exemples                             |
| --------------- | ------------------------------------ |
| Salaire de base | Rémunération principale              |
| Primes          | Fonction, responsabilité, rendement  |
| Indemnités      | Transport, logement, mission         |
| Avantages       | Avantages en nature ou autres droits |
| Retenues        | Retenues autorisées                  |
| Cotisations     | Cotisations sociales applicables     |
| Impôts          | Impôts et prélèvements applicables   |

Ces éléments sont des catégories fonctionnelles. Les taux, assiettes, plafonds, exonérations et conditions d'application devront être déterminés selon le statut de l'agent, les textes en vigueur et les règles de chaque institution.

### B. Processus de paie

1\. Ouverture de la période

Exemple : novembre 2026

2\. Récupération des données RH

Contrats, grades, affectations, présences, primes

3\. Calcul automatique

Brut, retenues, cotisations et net

4\. Contrôle et vérification

Anomalies, doublons et variations

5\. Validation hiérarchique et financière

6\. Clôture de la paie

Verrouillage du calcul approuvé

7\. Bulletins et états de paiement générés

### C. Formule générale de calcul

\\[ \text{Brut} = \text{Salaire de base} + \text{Primes} + \text{Indemnités} \\]

\\[ \text{Net à payer} = \text{Brut} - \text{Retenues} - \text{Cotisations salariales} - \text{Impôts} \\]

Cette formule est une représentation générale. Le moteur devra permettre de configurer les éléments qui s'appliquent réellement à chaque catégorie d'agents.

### D. Fonctions indispensables du moteur de paie

- Configuration des rubriques salariales.
- Gestion des grilles de rémunération.
- Gestion des barèmes et règles de calcul.
- Gestion des périodes mensuelles.
- Gestion des avances.
- Gestion des rappels.
- Gestion des régularisations.
- Gestion des primes exceptionnelles.
- Calcul individuel et collectif.
- Simulation avant validation.
- Comparaison avec la période précédente.
- Détection des variations anormales.
- Validation à plusieurs niveaux.
- Édition des bulletins PDF.
- Génération des états Excel.
- Historique des paies clôturées.

### E. Contrôles de sécurité financière

Une paie clôturée ne doit pas être modifiée directement.

En cas d'erreur, le système devra enregistrer une régularisation ou une correction sur une période ultérieure, avec justification et approbation.

Il faudra également prévoir :

- Séparation entre préparateur et valideur.
- Contrôle des doublons de paiement.
- Historique des changements de rémunération.
- Journalisation des simulations et validations.
- Protection des bulletins individuels.
- Export des données financières selon les permissions.

Point important : le SIGRH pourra calculer et préparer les états de paie. Le transfert effectif de fonds aux agents nécessitera une intégration avec les banques ou opérateurs de paiement, si l'institution souhaite automatiser cette étape.

## 4.3. Présences et pointage hybride

Le système devra accepter trois sources de données :

1. Terminaux biométriques.
2. Saisie manuelle autorisée.
3. Import de fichiers ou données provenant d'un système externe.

### Architecture de collecte

Sources de pointage

Biométrie

Saisie RH

Import

Service de collecte et normalisation

Identification de l'agent • Horodatage • Source • Contrôle de doublons

Moteur de gestion du temps

Retards • Absences • Heures supplémentaires • Gardes

Validation RH et données exploitables pour la paie

### Gestion des événements de pointage

Chaque événement devra enregistrer :

- Identifiant de l'événement.
- Agent concerné.
- Institution.
- Site.
- Terminal source.
- Date et heure.
- Type d'événement : entrée, sortie ou autre événement configuré.
- Méthode : biométrie, saisie manuelle ou import.
- Identifiant externe.
- Statut de validation.

Un événement brut ne doit pas être écrasé lorsqu'un responsable corrige une anomalie. La correction doit être enregistrée séparément, avec son auteur, sa date et sa justification.

### Cas particulier du COUSP

Prévoir des horaires configurables :

- Journée normale.
- Travail de nuit.
- Garde de 12 heures.
- Garde de 24 heures, si applicable.
- Permanence.
- Rotation d'équipe.
- Mobilisation exceptionnelle.

Les règles exactes de calcul des heures supplémentaires et des gardes seront définies par l'institution.

## 4.4. Architecture hybride Cloud-Edge

L'architecture hybride permettra de maintenir certaines opérations locales lorsque la connexion Internet est indisponible.

### Principe

Cloud central SIGRH

PostgreSQL principal • Laravel API • Gestion RH nationale • Paie • Reporting

Serveur Edge INSP

Collecte des pointages, file locale, synchronisation

Serveur Edge COUSP

Collecte des pointages, file locale, synchronisation

Les échanges sont sécurisés, authentifiés et synchronisés à la reprise de la connexion.

### Opérations pouvant fonctionner localement

- Collecte des pointages biométriques.
- Conservation temporaire des événements.
- Consultation des horaires et plannings préchargés.
- Enregistrement local des événements en attente de synchronisation.

### Opérations à maintenir centralisées

- Validation finale de la paie.
- Gestion des règles de rémunération.
- Clôture des périodes de paie.
- Administration nationale.
- Consolidation des effectifs.
- Reporting national.

### Mécanisme de synchronisation

Chaque événement local doit avoir :

```
event_id
organization_id
site_id
device_id
sequence_number
event_type
occurred_at
received_at
sync_status
payload
```

La synchronisation doit être :

- Idempotente : un même événement reçu plusieurs fois ne crée pas de doublon.
- Authentifiée : chaque serveur Edge possède une identité propre.
- Traçable : chaque envoi et accusé de réception est enregistré.
- Reprise sur erreur : les événements non transmis restent en attente.
- Horodatée : les heures de l'événement et de sa réception sont distinctes.

Je recommande de ne pas autoriser la clôture d'une paie sur une période dont les pointages locaux attendus ne sont pas encore synchronisés ou explicitement justifiés.

# 5. Modèle conceptuel de données (MCD) préliminaire

La base devra être conçue autour de domaines fonctionnels clairement séparés.

## 5.1. Domaine organisationnel et administratif

| Table                 | Rôle                                |
| --------------------- | ----------------------------------- |
| organizations         | Institutions                        |
| organization_settings | Paramètres institutionnels          |
| provinces             | Provinces                           |
| sites                 | Implantations géographiques         |
| departments           | Directions et services              |
| positions             | Postes et fonctions                 |
| job_grades            | Grades et catégories                |
| people                | Identité des personnes              |
| employees             | Dossiers institutionnels des agents |
| employee_contacts     | Contacts                            |
| employee_documents    | Documents                           |
| employment_contracts  | Contrats                            |
| employee_assignments  | Affectations                        |
| career_events         | Historique de carrière              |

## 5.2. Domaine recrutement et formation

| Table                 | Rôle                        |
| --------------------- | --------------------------- |
| recruitment_plans     | Plans de recrutement        |
| recruitment_offers    | Offres                      |
| candidates            | Candidats                   |
| applications          | Candidatures                |
| candidate_evaluations | Évaluations                 |
| training_programs     | Programmes de formation     |
| training_sessions     | Sessions                    |
| employee_trainings    | Participations              |
| competencies          | Référentiel des compétences |
| employee_competencies | Compétences des agents      |

## 5.3. Domaine temps et présence

| Table                  | Rôle                   |
| ---------------------- | ---------------------- |
| work_schedules         | Horaires               |
| work_shifts            | Types de rotation      |
| attendance_devices     | Terminaux de pointage  |
| attendance_events      | Événements bruts       |
| attendance_adjustments | Corrections            |
| attendance_summaries   | Synthèses              |
| absence_records        | Absences               |
| overtime_records       | Heures supplémentaires |
| leave_types            | Types de congés        |
| leave_requests         | Demandes               |
| leave_balances         | Soldes                 |

## 5.4. Domaine paie

| Table                  | Rôle                                |
| ---------------------- | ----------------------------------- |
| salary_grids           | Grilles salariales                  |
| salary_scales          | Échelons et barèmes                 |
| payroll_components     | Rubriques de paie                   |
| payroll_rules          | Règles de calcul                    |
| employee_compensations | Éléments de rémunération des agents |
| payroll_periods        | Périodes                            |
| payroll_runs           | Exécutions de paie                  |
| payroll_run_items      | Résultats par agent                 |
| payroll_calculations   | Détail des calculs                  |
| payroll_adjustments    | Régularisations                     |
| payslips               | Bulletins                           |
| payroll_approvals      | Validations                         |
| payment_batches        | Lots de paiement                    |
| payment_records        | Résultats de paiement               |

Les règles de paie doivent être versionnées et liées à une période d'application. Il faut pouvoir retrouver précisément la règle qui a servi à calculer un bulletin historique.

## 5.5. Domaine carrière et administration

| Table                  | Rôle                    |
| ---------------------- | ----------------------- |
| performance_cycles     | Campagnes d'évaluation  |
| performance_reviews    | Évaluations             |
| performance_objectives | Objectifs               |
| missions               | Missions                |
| mission_participants   | Participants            |
| disciplinary_cases     | Dossiers disciplinaires |
| disciplinary_decisions | Décisions               |
| awards                 | Distinctions            |
| employee_exits         | Départs                 |
| retirement_records     | Retraites               |

## 5.6. Domaine sécurité et infrastructure

| Table              | Rôle                           |
| ------------------ | ------------------------------ |
| users              | Comptes                        |
| roles              | Rôles                          |
| permissions        | Permissions                    |
| user_organizations | Rattachements des utilisateurs |
| notifications      | Notifications                  |
| audit_logs         | Audit                          |
| edge_devices       | Serveurs et appareils Edge     |
| sync_events        | Événements de synchronisation  |
| integration_logs   | Journaux d'intégration         |

## 5.7. Relations fondamentales

```
erDiagram
    ORGANIZATIONS ||--o{ EMPLOYEES : possede
    PEOPLE ||--o{ EMPLOYEES : identifie
    ORGANIZATIONS ||--o{ DEPARTMENTS : organise
    DEPARTMENTS ||--o{ EMPLOYEES : regroupe
    EMPLOYEES ||--o{ EMPLOYMENT_CONTRACTS : signe
    EMPLOYEES ||--o{ EMPLOYEE_ASSIGNMENTS : recoit
    EMPLOYEES ||--o{ ATTENDANCE_EVENTS : pointe
    EMPLOYEES ||--o{ LEAVE_REQUESTS : demande
    EMPLOYEES ||--o{ PAYROLL_RUN_ITEMS : remunere
    PAYROLL_PERIODS ||--o{ PAYROLL_RUNS : contient
    PAYROLL_RUNS ||--o{ PAYROLL_RUN_ITEMS : produit
    PAYROLL_RUN_ITEMS ||--o{ PAYSLIPS : genere
    EMPLOYEES ||--o{ EMPLOYEE_TRAININGS : participe
    TRAINING_SESSIONS ||--o{ EMPLOYEE_TRAININGS : accueille
    ORGANIZATIONS ||--o{ SITES : dispose
    SITES ||--o{ ATTENDANCE_DEVICES : heberge
```

Ce schéma est une base de conception. Les cardinalités, contraintes et relations supplémentaires seront affinées dans le MCD complet.

# 6. Règles de gestion essentielles

| Code  | Règle                                                                                                                          |
| ----- | ------------------------------------------------------------------------------------------------------------------------------ |
| RG001 | Chaque institution possède un identifiant unique.                                                                              |
| RG002 | Chaque dossier agent appartient à une organisation.                                                                            |
| RG003 | Le matricule est unique au sein de son institution.                                                                            |
| RG004 | Les contrats sont historisés et ne sont pas supprimés après validation.                                                        |
| RG005 | Toute affectation est historisée.                                                                                              |
| RG006 | Les pointages bruts sont conservés.                                                                                            |
| RG007 | Une correction de présence exige une justification et une autorisation.                                                        |
| RG008 | Une paie ne peut être clôturée sans validation.                                                                                |
| RG009 | Une paie clôturée ne peut être modifiée directement.                                                                           |
| RG010 | Toute modification de rémunération est historisée.                                                                             |
| RG011 | Les règles de calcul de paie sont versionnées.                                                                                 |
| RG012 | Un agent ne peut être payé deux fois pour une même période et une même relation d'emploi, sauf cas de régularisation autorisé. |
| RG013 | Les soldes de congés doivent être calculés à partir des droits et consommations validés.                                       |
| RG014 | Les accès interinstitutionnels sont interdits par défaut.                                                                      |
| RG015 | Les opérations sensibles sont auditées.                                                                                        |
| RG016 | Les données Edge non synchronisées sont identifiables.                                                                         |
| RG017 | Les bulletins et documents financiers sont protégés.                                                                           |
| RG018 | Toute clôture financière doit conserver les données et paramètres utilisés pour le calcul.                                     |

# 7. Sécurité, conformité et gouvernance

Le système manipulera des données personnelles, administratives et financières. Il devra donc appliquer une politique de sécurité stricte.

### 7.1. Gestion des accès

Prévoir notamment :

- Administrateur national.
- Administrateur institutionnel.
- Directeur général.
- Directeur RH.
- Responsable paie.
- Gestionnaire RH.
- Responsable de site.
- Chef de service.
- Agent.
- Auditeur.
- Administrateur technique.

Les droits seront définis par rôle, institution, site, service et, lorsque nécessaire, dossier individuel.

### 7.2. Protection des informations

- Chiffrement HTTPS/TLS.
- Chiffrement des sauvegardes.
- Stockage privé des documents.
- Authentification multifacteur pour les profils sensibles.
- Gestion sécurisée des mots de passe.
- Journalisation des consultations de données financières.
- Contrôle des exports.
- Politique de conservation et d'archivage.
- Procédure de gestion des incidents.

### 7.3. Données biométriques

Il est préférable de ne pas centraliser les empreintes digitales ou les gabarits biométriques si le terminal peut effectuer lui-même la vérification et transmettre uniquement le résultat de pointage.

Cette approche réduit l'exposition des données biométriques. Les règles de traitement, de conservation et de protection devront être validées juridiquement et institutionnellement avant le déploiement.

# 8. Exigences non fonctionnelles Enterprise

Les valeurs ci-dessous constituent des objectifs de conception à confirmer par une étude de charge.

| Critère                  | Cible proposée                             |
| ------------------------ | ------------------------------------------ |
| Disponibilité Cloud      | 99,9 %                                     |
| Performance API courante | P95 inférieur à 2 secondes                 |
| Transactions financières | Cohérence transactionnelle stricte         |
| Sécurité                 | MFA et contrôle d'accès granulaire         |
| Sauvegarde               | Quotidienne complète et journaux fréquents |
| RPO                      | 15 minutes, cible                          |
| RTO                      | 4 heures, cible                            |
| Traçabilité              | 100 % des opérations sensibles             |
| Évolutivité              | Ajout d'organisations et de sites          |
| Compatibilité            | Navigateurs modernes                       |
| Interface                | Responsive                                 |
| Synchronisation Edge     | Reprise automatique et idempotence         |

RPO désigne la quantité maximale de données que l'organisation accepte de perdre après un incident. RTO désigne le délai maximal visé pour remettre le service en fonctionnement.

Ces objectifs doivent être accompagnés de procédures et de tests réels de restauration et de reprise.

# 9. API et intégrations externes

Le backend exposera des API versionnées.

Exemples de routes :

| Domaine          | Route indicative                          |
| ---------------- | ----------------------------------------- |
| Authentification | `POST /api/v1/auth/login`                 |
| Agents           | `GET /api/v1/employees`                   |
| Dossier agent    | `GET /api/v1/employees/{id}`              |
| Contrats         | `GET /api/v1/contracts`                   |
| Congés           | `POST /api/v1/leave-requests`             |
| Présences        | `POST /api/v1/attendance/events`          |
| Paie             | `POST /api/v1/payroll/runs`               |
| Simulation       | `POST /api/v1/payroll/runs/{id}/simulate` |
| Validation       | `POST /api/v1/payroll/runs/{id}/approve`  |
| Bulletins        | `GET /api/v1/payslips/{id}`               |
| Reporting        | `GET /api/v1/reports/workforce`           |
| Synchronisation  | `POST /api/v1/edge/sync`                  |

Les API devront utiliser :

- Authentification sécurisée.
- Autorisations par organisation.
- Validation des entrées.
- Pagination.
- Gestion normalisée des erreurs.
- Limitation de débit.
- Idempotency keys pour les opérations concernées.
- Documentation OpenAPI.

### Intégrations à prévoir

1. Pointeuses biométriques Hikvision ou autres marques compatibles.
2. Systèmes de messagerie électronique.
3. SMS et notifications.
4. Solutions bancaires ou opérateurs de paiement.
5. Outils d'identification, si des API officielles sont disponibles.
6. Systèmes administratifs ou financiers institutionnels.

La compatibilité avec les terminaux biométriques devra être vérifiée modèle par modèle : protocole, API, SDK, formats d'export et possibilités de fonctionnement local.

# 10. Déploiement technique

Je recommande trois environnements distincts :

| Environnement | Utilisation                                |
| ------------- | ------------------------------------------ |
| Development   | Développement et tests unitaires           |
| Staging       | Recette fonctionnelle et validation métier |
| Production    | Exploitation réelle                        |

### Architecture de production envisagée

- Reverse proxy Nginx.
- Instances frontend Next.js.
- Instances API Laravel.
- Workers Laravel pour les traitements asynchrones.
- PostgreSQL avec réplication et sauvegardes.
- Redis.
- MinIO ou stockage S3.
- Serveurs Edge dans les institutions.
- Supervision et centralisation des logs.

Le serveur Edge ne devra pas devenir une seconde source de vérité pour la paie. Son rôle principal sera de collecter, conserver temporairement et transmettre les données locales autorisées.

# 11. Plan de développement

Je recommande de procéder par lots fonctionnels, en validant chaque lot avant d'engager le suivant.

| Lot | Contenu                                          | Priorité |
| --- | ------------------------------------------------ | -------- |
| L01 | Socle technique, sécurité et multi-organisations | Critique |
| L02 | Organisation et structure administrative         | Critique |
| L03 | Dossiers agents et documents                     | Critique |
| L04 | Contrats, statuts et carrières                   | Critique |
| L05 | Présences, horaires et pointage                  | Haute    |
| L06 | Congés et permissions                            | Haute    |
| L07 | Moteur de paie et rémunérations                  | Critique |
| L08 | Bulletins et paiements                           | Critique |
| L09 | Recrutement et intégration                       | Moyenne  |
| L10 | Formations et compétences                        | Moyenne  |
| L11 | Évaluations et discipline                        | Moyenne  |
| L12 | Missions et départs                              | Moyenne  |
| L13 | Reporting et tableaux de bord                    | Haute    |
| L14 | Serveurs Edge et synchronisation                 | Haute    |
| L15 | Tests, recette et déploiement                    | Critique |

### Durée indicative

Pour une solution Enterprise complète, je propose une première estimation de 8 à 12 mois, avec une équipe dédiée comprenant :

- 1 chef de projet / analyste métier.
- 1 architecte logiciel.
- 2 développeurs backend Laravel.
- 2 développeurs frontend Next.js.
- 1 ingénieur base de données / DevOps.
- 1 ingénieur QA / tests.
- 1 ou plusieurs référents RH et paie côté institution.

Cette durée dépendra particulièrement de la disponibilité des règles de paie, de la qualité des données historiques et des possibilités d'intégration biométrique.

# 12. Critères de recette et de validation

Avant la mise en production, les scénarios suivants devront être testés.

| N°  | Scénario                        | Résultat attendu                                   |
| --- | ------------------------------- | -------------------------------------------------- |
| T01 | Création de deux institutions   | Chaque institution dispose de son espace           |
| T02 | Consultation croisée des agents | Accès interinstitutionnel refusé sans autorisation |
| T03 | Création d'un agent             | Dossier correctement enregistré                    |
| T04 | Mutation d'un agent             | Historique conservé                                |
| T05 | Pointage biométrique            | Événement enregistré et identifié                  |
| T06 | Saisie manuelle                 | Justification et auteur enregistrés                |
| T07 | Perte de connexion Internet     | Collecte locale maintenue                          |
| T08 | Reprise de connexion            | Synchronisation sans doublons                      |
| T09 | Calcul de paie                  | Résultat conforme aux règles validées              |
| T10 | Validation de paie              | Séparation préparateur/valideur respectée          |
| T11 | Clôture de paie                 | Résultat verrouillé et historisé                   |
| T12 | Génération bulletin             | Document individuel correctement produit           |
| T13 | Demande de congé                | Circuit de validation respecté                     |
| T14 | Sauvegarde et restauration      | Données récupérables                               |
| T15 | Audit                           | Opérations sensibles retrouvables                  |

# 13. Les décisions métier qui restent à obtenir

L'architecture est suffisamment définie pour commencer la conception de la base de données. Cependant, certains paramètres ne doivent pas être inventés.

Les plus importants sont :

- Les catégories d'agents et statuts administratifs applicables.
- Les grilles salariales officielles.
- Les règles de calcul des primes et indemnités.
- Les règles fiscales et sociales applicables.
- Les modalités de validation et de paiement des salaires.
- Les règles de congés et d'absences.
- Les modèles de pointage et les terminaux effectivement utilisés.
- Les politiques de conservation des dossiers du personnel.

Ces éléments devront être collectés auprès des services RH, financiers et juridiques des institutions concernées.

# 14. Prochaine étape : conception de la base de données

Je recommande maintenant de passer à la conception technique des données, dans cet ordre :

1. MCD complet

   Toutes les entités, associations, cardinalités et règles de gestion.
2. Dictionnaire de données

   Description détaillée de chaque table, champ, type, contrainte et index.
3. MLD

   Modèle relationnel avec les clés primaires et étrangères.
4. MPD PostgreSQL

   Structure SQL réelle, contraintes, index, vues et politiques RLS.
5. Architecture Laravel

   Modules, modèles Eloquent, services, repositories, policies, jobs et événements.
6. Architecture Next.js

   Pages, composants, tableaux de bord, formulaires et navigation.
7. Spécification API

   Endpoints, formats de données, validations et réponses.

Mon conseil : commençons par le MCD et le dictionnaire de données, en accordant une attention particulière aux trois domaines les plus complexes : le multi-organisations, le moteur de paie et la synchronisation des présences entre Cloud et serveurs locaux.

C'est cette fondation qui permettra de construire un SIGRH réellement exploitable par l'INSP, le COUSP et les autres institutions publiques de santé, sans devoir reconstruire la base de données à chaque nouvelle évolution.
https://github.com/christiankass/DRH.git