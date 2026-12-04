# SIGRH — Système Intégré de Gestion des Ressources Humaines

Plateforme Web multi-institutions de gestion des ressources humaines pour les établissements
publics de santé de la République Démocratique du Congo (INSP, COUSP, directions du ministère,
divisions provinciales, hôpitaux, programmes).

*Integrated HR management platform for public-health institutions in the DRC. The application
is bilingual (French and English).*

## Pile technique

Next.js + TypeScript (interface), Laravel (API et règles métier), PostgreSQL (données, RLS),
Redis (cache, files), stockage S3 (documents ; SeaweedFS en développement), Docker. Hébergement hybride : Cloud central et
serveurs locaux (Edge) pour la collecte des pointages hors connexion.

## État

| Phase | Statut |
|---|---|
| Cahier des charges | [docs/cahier-des-charges.md](docs/cahier-des-charges.md) |
| Conception de la base de données (MCD, MLD, MPD, dictionnaire) | [docs/database](docs/database/README.md) |
| Architecture Laravel, Next.js, API | [docs/architecture](docs/architecture/README.md) |
| Guide utilisateur avec captures (français et anglais) · *User guide* | [docs/guide](docs/guide/README.md) |
| Lot L01 : socle technique, sécurité, multi-organisations | [backend](backend/README.md), [frontend](frontend/README.md) |

## Démarrage rapide (Docker)

**Windows :** installer Docker Desktop, puis double-cliquer sur `demarrer.bat` à la racine du dépôt.
Le script prépare la configuration, démarre tout et ouvre l'interface. Arrêt : `arreter.bat`.
Guide pas à pas (français et anglais) : [docs/docker/README.md](docs/docker/README.md).

*Windows: install Docker Desktop, then double-click `demarrer.bat`. Step-by-step guide (French and
English): [docs/docker/README.md](docs/docker/README.md).*

Autres systèmes :

```bash
cp .env.docker.example .env           # renseigner les mots de passe
cp backend/.env.example backend/.env  # renseigner APP_KEY
docker compose up -d --build          # migrations, données et stockage sont préparés au démarrage
```

Interface : http://localhost:3000 · API : http://localhost:8000/api/v1/health

## Tests

| Partie | Commande |
|---|---|
| Schéma SQL (scénarios T01-T15) | `database/scripts/test.sh` |
| API Laravel (RLS active) | `backend/scripts/test.sh` |
| Interface | `cd frontend && npm run i18n:check && npm run lint && npm run typecheck && npm run build` |
