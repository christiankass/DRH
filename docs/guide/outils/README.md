# Refaire les captures du guide · *Retaking the guide screenshots*

Ces scripts chargent des **données d'exemple fictives** dans une installation **locale** de SIGRH
(base neuve, `APP_ENV=local`, comptes de démonstration du `DemoSeeder`), puis photographient
chaque écran en français et en anglais. Ne jamais les lancer sur une base réelle.

*These scripts load **fictitious example data** into a **local** SIGRH installation, then
screenshot each screen in French and English. Never run them against a real database.*

## Prérequis · *Prerequisites*

- API sur `http://localhost:8000` lancée avec `AUTH_MFA_REQUIRED_FOR_SENSITIVE=false` (les droits
  de paie et de discipline exigent sinon la vérification en deux étapes) et
  `API_RATE_PER_MINUTE=5000` ;
- interface sur `http://localhost:3000` (`npm run build` puis `next start`, `COOKIE_SECURE=false`) ;
- Python 3 avec `requests`, Node.js avec `playwright`, `psql` avec un accès propriétaire à la base
  (variables `PGHOST`, `PGUSER`, `PGPASSWORD`, `PGDATABASE`).

## Étapes · *Steps*

```bash
cd docs/guide/outils
python3 seed_01_structure.py   # comptes d'exemple, structure, agents, contrats, carrières, documents
python3 seed_02_temps_paie.py  # présences, congés et circuits, paie, avantages
python3 seed_03_suivi.py       # recrutement, formations, évaluations, discipline, missions, départs, Edge
python3 ids.py > /tmp/ids.json # fiches à photographier
node captures.js /tmp/ids.json /tmp/captures   # puis copier dans ../captures/{fr,en}
```

Les scripts sont rejouables : ce qui existe déjà n'est pas recréé. Ils créent aussi les comptes
d'exemple `dg@`, `paie@`, `adjoint@`, `chef.epi@` et `agent@insp.test` (mot de passe des comptes
de démonstration), nécessaires aux validations « par une autre personne ». Les dates des données
(novembre et décembre 2026) correspondent à la date des captures ; à une autre date, certains
écrans (mois en cours, demandes à venir) seront différents.
