# Règles officielles de la RDC appliquées par défaut · *Official DRC rules loaded by default*

Recherche documentaire du **5 décembre 2026**. Les valeurs ci-dessous sont dans
`backend/app/Modules/Organization/Reference/RdcOfficialRules.php` (source de vérité) et se chargent
dans une institution avec le bouton **Paramètres › Règles officielles de la RDC** ou la commande :

```bash
php artisan sigrh:rdc-defaults INSP          # une ou plusieurs institutions (codes)
php artisan sigrh:rdc-defaults all           # toutes les institutions
```

Le chargement est **non destructif** : un paramètre déjà saisi, un type de congé ou une rubrique de
paie de même code n'est jamais remplacé. Les **règles de paie arrivent en brouillon** : il faut
indiquer à quels agents elles s'appliquent (conditions par type de contrat), puis les faire valider
par une autre personne que leur auteur. Les jours fériés légaux nationaux sont chargés d'office par
`db:seed` (référentiel commun, 2026 à 2030).

*Loading never overwrites a value already entered. Payroll rules are created as drafts: state which
staff they apply to, then have them approved by someone other than their author. National public
holidays are loaded for 2026-2030 by `db:seed`.*

Statut : **Confirmé** = lu dans le texte officiel ou sur le site de l'organisme public concerné ;
**À vérifier** = trouvé seulement dans une source secondaire, ou texte ambigu.

## 1. Retraite · *Retirement*

| Paramètre | Valeur | Source | Statut |
|---|---|---|---|
| `retirement.age_limit` | 65 ans | Loi n° 16/013 du 15/07/2016 (statut des agents de carrière des services publics de l'État), art. 80 | Confirmé |
| `retirement.max_service_years` (nouveau) | 35 ans de carrière | Même loi, art. 80 : retraite d'office au premier des deux termes atteint | Confirmé |

Les prévisions de départ (écran Retraite et départs, rapport des retraites) prennent désormais le
premier terme atteint et indiquent le motif (âge ou durée de carrière). La durée de carrière est
comptée depuis la **date d'engagement** du dossier agent : pour un agent venu d'un autre service de
l'État, vérifier que cette date est bien celle de l'entrée dans la carrière.

Agents sous Code du travail (CNSS, loi n° 16/009) : pension de 60 à 65 ans avec 180 mois
d'assurance (profil ISSA 2024). Âge non chargé : la loi 16/013 s'applique aux agents de carrière,
qui sont la majorité des institutions publiques de santé. **À trancher par l'institution** si elle
emploie des contractuels.

## 2. Congés · *Leave*

### Agents de carrière (loi n° 16/013) — chargés actifs

| Code | Congé | Droit | Article | Statut |
|---|---|---|---|---|
| RECONST | Congé de reconstitution (annuel) | 30 jours ouvrables par année entière de service | art. 26-27 | Confirmé |
| MATERNITE | Maternité | 14 semaines consécutives (98 jours calendaires), dont 8 au moins après l'accouchement | art. 30 | Confirmé |
| MALADIE | Maladie | Durée fixée par le médecin ; 6 mois sur 12 peuvent entraîner la disponibilité d'office | art. 28, 36 | Confirmé |
| CIRC_MARIAGE | Mariage de l'agent | 3 jours ouvrables | art. 29 | Confirmé |
| CIRC_ACCOUCH | Accouchement de l'épouse | 4 jours ouvrables | art. 29 | Confirmé |
| CIRC_DECES_1 | Décès du conjoint ou d'un parent au 1er degré | 6 jours ouvrables | art. 29 | Confirmé |
| CIRC_DECES_2 | Décès d'un parent ou allié au 2e degré | 3 jours ouvrables | art. 29 | Confirmé |
| CIRC_DEMENAG | Déménagement | 2 jours ouvrables | art. 29 | Confirmé |
| CIRC_MARIAGE_ENF | Mariage d'un enfant | 2 jours ouvrables | art. 29 | Confirmé |

### Agents sous Code du travail (loi n° 015/2002 modifiée par la loi n° 16/010) — chargés inactifs

| Code | Congé | Droit | Article | Statut |
|---|---|---|---|---|
| CT_ANNUEL | Congé annuel | 1 jour ouvrable par mois (12 j/an), 1,5 j pour les moins de 18 ans, + 1 jour par tranche de 5 ans d'ancienneté | art. 140-141 | À vérifier |
| CT_MATERNITE | Maternité | 14 semaines (6 avant, 8 après), 2/3 de la rémunération | art. 130 | À vérifier |
| CT_CIRC_* | Circonstance | mariage 2 j, accouchement de l'épouse 2 j, décès 1er degré 4 j, décès 2e degré 2 j, mariage d'un enfant 1 j | art. 146 | À vérifier |

### Jours fériés légaux · *Public holidays* (ordonnance n° 23/042 du 30 mars 2023) — Confirmé

1er janvier (Nouvel An), 4 janvier (martyrs de l'indépendance), 16 janvier (L.-D. Kabila),
17 janvier (P. E. Lumumba), 6 avril (Simon Kimbangu et conscience africaine), 1er mai (travail),
17 mai (forces armées), 30 juin (indépendance), 1er août (parents), 25 décembre (Noël).

## 3. Paie : cotisations et impôt · *Payroll: contributions and tax*

| Rubrique | Calcul | Source | Effet | Statut |
|---|---|---|---|---|
| CNSSAP_PENS_AG (agent) | 4 % du traitement de base | Arrêté interministériel n° 002/CAB.VMPIN/FP-MA-ISP/MINETAT/BUDGET/MIN.FINANCES du 30/12/2022, art. 3 | 01/01/2023 | Confirmé |
| CNSSAP_PENS_ET (État) | 8 % du traitement de base | même arrêté, art. 3 | 01/01/2023 | Confirmé |
| CNSSAP_RISQ_ET (État) | 1 % du traitement de base | même arrêté, art. 4 | 01/01/2023 | Confirmé |
| CNSS_PENS_SAL (salarié) | 5 % des rémunérations soumises à cotisation | Loi n° 16/009 ; décret n° 18/041 du 24/11/2018 (via profil ISSA 2024) | 2019 | À vérifier |
| CNSS_PENS_PAT (employeur) | 5 % | idem | 2019 | À vérifier |
| CNSS_RISQ_PAT (employeur) | 1,5 % (jusqu'à 3 % pour les activités à risque) | idem | 2019 | À vérifier |
| CNSS_PF_PAT (employeur) | 6,5 % | idem | 2019 | À vérifier |
| IPR_BASE (information) | rémunérations imposables − cotisations salariales CNSSAP/CNSS | pratique IPR | 01/01/2026 | À vérifier |
| IPR (impôt) | barème mensuel ci-dessous, plafond 30 % de la base, minimum 2 000 FC | OL n° 69/009 art. 84, LF n° 19/005 ; loi n° 23/053 (IRPP) | 01/01/2026 | À vérifier |

Barème annuel (CDF) divisé par 12 : 0-162 000 : 3 % · 162 000-1 800 000 : 15 % ·
1 800 000-3 600 000 : 30 % · au-delà : 40 %.

## 4. Valeurs introuvables ou incertaines · *Missing or uncertain values*

1. **IRPP 2026.** La loi n° 23/053 du 30/11/2023 remplace l'IPR depuis le 1er janvier 2026. Les
   sources consultées reprennent le même barème 3/15/30/40 %, mais le texte intégral (retenue à la
   source, abattements, plafond, minimum, réduction pour charges de famille) n'a pas pu être lu
   (Journal officiel payant). La **réduction pour personnes à charge** n'est donc pas chargée.
   À faire confirmer par la DGI ou le service fiscal.
2. **Taux IPR des agents de l'État.** Un protocole avec l'intersyndicale (novembre 2021) annonce
   une retenue réduite à 3 % pour les agents de l'État ; aucun texte d'application trouvé.
3. **CNSSAP, régime complémentaire.** L'agent cotise aussi 4 % sur ses primes permanentes et de
   corps (arrêté de 2022, art. 3). Rubrique non créée : il faut d'abord savoir quelles primes de
   l'institution sont « permanentes ou de corps ».
4. **CNSS.** Taux lus dans le profil ISSA 2024, pas dans le décret n° 18/041 lui-même. Assiette
   minimale : SMIG (montant actuel non vérifié). Aucun plafond trouvé.
5. **Devise.** Le barème IPR est en francs congolais : une paie calculée en USD doit d'abord être
   convertie (taux de change du jour de paie) ; la formule actuelle suppose une paie en CDF.
6. **Report du congé de reconstitution** (art. 27, « cumul sur deux années… à hauteur d'au moins
   les trois quarts ») : formulation ambiguë, `max_carry_over_days` laissé vide.
7. **Samedi** : le Code du travail compte en jours ouvrables (le samedi l'est en général) ; la
   pratique de l'administration publique n'a pas été trouvée. `leave.count_saturday` non chargé.
8. **Jour férié tombant un dimanche** : l'ordonnance prévoit un report, mais les sources ne
   concordent pas sur le jour (veille ou lendemain). Aucun report automatique.
9. **Grilles salariales (barème des traitements par grade), primes et allocations familiales** :
   fixées par le Gouvernement et par l'institution, non publiées sous une forme exploitable.
   Elles restent à saisir (décisions D-PAIE-1 et D-PAIE-2).

## 5. Décisions de l'institution du 5 décembre 2026

- **Paie validée en deux niveaux** (`payroll.approval_levels` = 2) : chargé avec les règles RDC.
- **Échelle des formations de 1 à 5** confirmée (niveau 1 = notions, 5 = expert).
