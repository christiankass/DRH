# Lancer SIGRH sur son PC avec Docker · *Run SIGRH on your PC with Docker*

[Français](#français) · [English](#english)

---

## Français

Ce guide permet de lancer SIGRH seul, sur un PC Windows, sans rien installer d'autre que
Docker Desktop. Tout le reste (base de données, API, interface, stockage des documents) tourne
dans Docker et se configure automatiquement.

### 1. Prérequis (une seule fois)

1. **Docker Desktop** installé et démarré : <https://www.docker.com/products/docker-desktop/>.
   Dans Docker Desktop, l'indicateur en bas à gauche doit afficher *Engine running*.
2. **Le code de SIGRH** sur le PC, au choix :
   - avec Git (recommandé, permet les mises à jour en un clic) :
     `git clone https://github.com/christiankass/drh.git D:\SIGRH`
   - sans Git : sur GitHub, bouton **Code → Download ZIP**, puis extraire le ZIP dans un dossier,
     par exemple `D:\SIGRH`.
3. Environ **8 Go d'espace disque** libre et une connexion Internet pour le premier lancement
   (téléchargement des images Docker).

### 2. Démarrer

Dans le dossier de SIGRH, **double-cliquer sur `demarrer.bat`**.

Le script :

1. vérifie que Docker répond (et lance Docker Desktop s'il est fermé) ;
2. crée les fichiers de configuration `.env` et `backend\.env` au premier lancement, avec des mots
   de passe et une clé d'application générés au hasard ;
3. choisit d'autres ports si 3000, 8000, 5432, 6379 ou 9000 sont déjà utilisés par un autre
   programme ;
4. construit et démarre les conteneurs, applique les migrations de la base et charge les données
   de référence et de démonstration ;
5. ouvre l'interface dans le navigateur.

Le **premier lancement prend 5 à 15 minutes** (construction des images). Les suivants prennent
moins d'une minute.

Quand la fenêtre affiche « SIGRH est démarré », l'interface est ouverte sur
<http://localhost:3000> (ou le port indiqué si 3000 était pris).

### 3. Se connecter

| Compte | Rôle |
|---|---|
| `admin@sigrh.test` | Administrateur national (toutes les institutions) |
| `drh@insp.test` | Directeur RH, INSP et COUSP |
| `agent@cousp.test` | Agent COUSP |

Mot de passe : celui affiché par le script, c'est-à-dire `DEMO_PASSWORD` de `backend\.env`, ou
`Sigrh-Demo-2026!` si cette valeur est vide. Ces comptes n'existent qu'en mode local
(`APP_ENV=local`).

La langue se change dans l'interface (français ou anglais).

### 4. Les autres boutons

| Fichier | Effet |
|---|---|
| `demarrer.bat` | Démarre SIGRH (ou le redémarre après une modification). |
| `arreter.bat` | Arrête SIGRH. Les données sont conservées. |
| `mettre-a-jour.bat` | Récupère la dernière version du code (`git pull`) puis redémarre. |
| `reinitialiser.bat` | **Efface toutes les données locales** (base, documents) et repart d'une base neuve. Demande une confirmation. |

Si on n'arrête pas SIGRH, il redémarre tout seul au prochain démarrage de Docker Desktop.

### 5. En cas de problème

| Symptôme | Solution |
|---|---|
| « Docker est introuvable » | Installer Docker Desktop, redémarrer le PC, relancer `demarrer.bat`. |
| « Docker ne répond pas » | Ouvrir Docker Desktop, attendre *Engine running*, relancer. Sous Windows, WSL 2 doit être activé (Docker Desktop le propose à l'installation). |
| La fenêtre se ferme ou un message rouge apparaît | Lire les dernières lignes : le script affiche l'état des conteneurs et leurs derniers messages. |
| Erreur de mot de passe PostgreSQL (`password authentication failed`) | Le fichier `.env` a été recréé alors que la base existait déjà. Remettre l'ancien `.env`, ou lancer `reinitialiser.bat` (efface les données). |
| Un port est déjà utilisé | Rien à faire : le script choisit un autre port et l'écrit dans `.env` (`SIGRH_WEB_PORT`, etc.). |
| « Windows a protégé votre ordinateur » au double-clic | Cliquer sur **Informations complémentaires → Exécuter quand même** (fichier téléchargé depuis Internet). |

Commandes utiles, depuis une invite PowerShell ouverte dans le dossier :

```powershell
docker compose ps -a              # état des conteneurs
docker compose logs -f api        # messages de l'API (Ctrl+C pour quitter)
powershell -ExecutionPolicy Bypass -File scripts\windows\sigrh.ps1 status
```

### 6. Ce qui tourne

| Service | Rôle | Adresse sur le PC |
|---|---|---|
| `web` | Interface Next.js | <http://localhost:3000> |
| `api` | API Laravel | <http://localhost:8000/api/v1/health> |
| `worker` | Tâches de fond (e-mails, traitements) | — |
| `postgres` | Base PostgreSQL 16 | `localhost:5432` |
| `redis` | Cache et files d'attente | `localhost:6379` |
| `storage` | Stockage des documents, compatible S3 (SeaweedFS) | <http://localhost:9000> |
| `setup`, `storage-init` | Tâches uniques au démarrage : migrations, données, compartiment des documents | — |

Les e-mails (invitations, mot de passe oublié) ne partent pas : ils sont écrits dans le journal
de l'API (`MAIL_MAILER=log`), visible avec `docker compose logs api`.

### 7. Sans Windows (macOS, Linux)

```bash
cp .env.docker.example .env           # renseigner les mots de passe
cp backend/.env.example backend/.env  # renseigner APP_KEY : base64: suivi de 32 octets aléatoires en base64
docker compose up -d --build
```

Puis ouvrir <http://localhost:3000>.

---

## English

This guide lets you run SIGRH on your own on a Windows PC, with nothing to install but Docker
Desktop. Everything else (database, API, web interface, document storage) runs in Docker and is
configured automatically.

### 1. Requirements (once)

1. **Docker Desktop** installed and running: <https://www.docker.com/products/docker-desktop/>.
   In Docker Desktop, the indicator at the bottom left must show *Engine running*.
2. **The SIGRH code** on the PC, either:
   - with Git (recommended, allows one-click updates):
     `git clone https://github.com/christiankass/drh.git D:\SIGRH`
   - without Git: on GitHub, **Code → Download ZIP**, then extract it to a folder such as `D:\SIGRH`.
3. About **8 GB of free disk space** and an Internet connection for the first start (Docker images
   are downloaded).

### 2. Start

In the SIGRH folder, **double-click `demarrer.bat`** ("start").

The script:

1. checks that Docker responds (and starts Docker Desktop if it is closed);
2. creates the `.env` and `backend\.env` configuration files on the first start, with randomly
   generated passwords and application key;
3. picks other ports if 3000, 8000, 5432, 6379 or 9000 are already used by another program;
4. builds and starts the containers, runs the database migrations and loads the reference and
   demo data;
5. opens the web interface in your browser.

The **first start takes 5 to 15 minutes** (images are built). Later starts take under a minute.

When the window shows "SIGRH is running", the interface is open at <http://localhost:3000> (or
the port shown if 3000 was taken).

### 3. Sign in

| Account | Role |
|---|---|
| `admin@sigrh.test` | National administrator (all institutions) |
| `drh@insp.test` | HR director, INSP and COUSP |
| `agent@cousp.test` | COUSP employee |

Password: the one shown by the script, that is `DEMO_PASSWORD` in `backend\.env`, or
`Sigrh-Demo-2026!` when that value is empty. These accounts exist only in local mode
(`APP_ENV=local`).

The language can be switched in the interface (French or English).

### 4. The other buttons

| File | What it does |
|---|---|
| `demarrer.bat` | Starts SIGRH (or restarts it after a change). |
| `arreter.bat` | Stops SIGRH. Data is kept. |
| `mettre-a-jour.bat` | Pulls the latest code (`git pull`), then restarts. |
| `reinitialiser.bat` | **Erases all local data** (database, documents) and starts on a fresh database. Asks for confirmation. |

If you do not stop SIGRH, it starts again on its own the next time Docker Desktop starts.

### 5. Troubleshooting

| Symptom | Fix |
|---|---|
| "Docker was not found" | Install Docker Desktop, restart the PC, run `demarrer.bat` again. |
| "Docker does not respond" | Open Docker Desktop, wait for *Engine running*, try again. On Windows, WSL 2 must be enabled (Docker Desktop offers it during installation). |
| A red message appears | Read the last lines: the script shows the container status and their last messages. |
| PostgreSQL password error (`password authentication failed`) | `.env` was recreated while the database already existed. Restore the old `.env`, or run `reinitialiser.bat` (erases data). |
| A port is already in use | Nothing to do: the script picks another port and writes it to `.env` (`SIGRH_WEB_PORT`, etc.). |
| "Windows protected your PC" on double-click | Click **More info → Run anyway** (file downloaded from the Internet). |

Useful commands, from a PowerShell prompt opened in the folder:

```powershell
docker compose ps -a              # container status
docker compose logs -f api        # API messages (Ctrl+C to quit)
powershell -ExecutionPolicy Bypass -File scripts\windows\sigrh.ps1 status
```

### 6. What runs

| Service | Role | Address on the PC |
|---|---|---|
| `web` | Next.js interface | <http://localhost:3000> |
| `api` | Laravel API | <http://localhost:8000/api/v1/health> |
| `worker` | Background jobs (e-mails, processing) | — |
| `postgres` | PostgreSQL 16 database | `localhost:5432` |
| `redis` | Cache and queues | `localhost:6379` |
| `storage` | S3-compatible document storage (SeaweedFS) | <http://localhost:9000> |
| `setup`, `storage-init` | One-off startup tasks: migrations, data, document bucket | — |

E-mails (invitations, forgotten password) are not sent: they are written to the API log
(`MAIL_MAILER=log`), visible with `docker compose logs api`.

### 7. Without Windows (macOS, Linux)

```bash
cp .env.docker.example .env           # fill in the passwords
cp backend/.env.example backend/.env  # fill in APP_KEY: base64: followed by 32 random bytes in base64
docker compose up -d --build
```

Then open <http://localhost:3000>.
