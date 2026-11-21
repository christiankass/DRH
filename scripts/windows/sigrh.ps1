# SIGRH : lancement local avec Docker Desktop (Windows).
# SIGRH: run locally with Docker Desktop (Windows).
#
# Utilisation / usage :  sigrh.ps1 start | stop | update | reset | status | logs
# Les fichiers demarrer.bat, arreter.bat, mettre-a-jour.bat et reinitialiser.bat à la racine
# du dépôt appellent ce script (double-clic).
# Compatible Windows PowerShell 5.1 et PowerShell 7.

param(
    [Parameter(Position = 0)]
    [ValidateSet('start', 'stop', 'update', 'reset', 'status', 'logs')]
    [string]$Action = 'start'
)

$ErrorActionPreference = 'Continue'
try { [Console]::OutputEncoding = [System.Text.Encoding]::UTF8 } catch { }

$Root = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
Set-Location $Root

$IsFrench = (Get-UICulture).TwoLetterISOLanguageName -eq 'fr'
$Locale = if ($IsFrench) { 'fr' } else { 'en' }

function Say([string]$Fr, [string]$En, [string]$Color = 'Gray') {
    if ($IsFrench) { Write-Host $Fr -ForegroundColor $Color } else { Write-Host $En -ForegroundColor $Color }
}
function Step([string]$Fr, [string]$En) { Write-Host ''; Say "==> $Fr" "==> $En" 'Cyan' }
function Fail([string]$Fr, [string]$En) {
    Write-Host ''
    Say "ERREUR : $Fr" "ERROR: $En" 'Red'
    exit 1
}

# --- Fichiers .env -------------------------------------------------------------------------

$Utf8NoBom = New-Object System.Text.UTF8Encoding($false)

function Read-Lines([string]$Path) {
    if (Test-Path $Path) { return [System.IO.File]::ReadAllLines($Path) } else { return @() }
}
function Get-EnvValue([string]$Path, [string]$Key) {
    foreach ($line in (Read-Lines $Path)) {
        if ($line -match "^\s*$([regex]::Escape($Key))\s*=(.*)$") { return $Matches[1].Trim().Trim('"') }
    }
    return ''
}
function Set-EnvValue([string]$Path, [string]$Key, [string]$Value) {
    $lines = New-Object System.Collections.Generic.List[string]
    $found = $false
    foreach ($line in (Read-Lines $Path)) {
        if ($line -match "^\s*#?\s*$([regex]::Escape($Key))\s*=") {
            if (-not $found) { $lines.Add("$Key=$Value"); $found = $true }
        } else { $lines.Add($line) }
    }
    if (-not $found) { $lines.Add("$Key=$Value") }
    [System.IO.File]::WriteAllLines($Path, $lines, $Utf8NoBom)
}
function New-Secret([int]$Length) {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789'.ToCharArray()
    $bytes = New-Object byte[] $Length
    $rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    $rng.GetBytes($bytes)
    -join ($bytes | ForEach-Object { $chars[$_ % $chars.Length] })
}
function New-AppKey {
    $bytes = New-Object byte[] 32
    [System.Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
    'base64:' + [Convert]::ToBase64String($bytes)
}

$RootEnv = Join-Path $Root '.env'
$BackendEnv = Join-Path $Root 'backend\.env'

function Initialize-EnvFiles {
    Step 'Préparation de la configuration' 'Preparing the configuration'
    if (-not (Test-Path $RootEnv)) {
        Copy-Item (Join-Path $Root '.env.docker.example') $RootEnv
        Say '  .env créé à partir de .env.docker.example' '  .env created from .env.docker.example'
    }
    $secrets = [ordered]@{ POSTGRES_PASSWORD = 24; SIGRH_OWNER_PASSWORD = 24; SIGRH_API_PASSWORD = 24; S3_ACCESS_KEY = 20; S3_SECRET_KEY = 40 }
    foreach ($key in $secrets.Keys) {
        if (-not (Get-EnvValue $RootEnv $key)) {
            Set-EnvValue $RootEnv $key (New-Secret $secrets[$key])
            Say "  $key généré" "  $key generated"
        }
    }
    if (-not (Test-Path $BackendEnv)) {
        Copy-Item (Join-Path $Root 'backend\.env.example') $BackendEnv
        Say '  backend\.env créé à partir de backend\.env.example' '  backend\.env created from backend\.env.example'
    }
    if (-not (Get-EnvValue $BackendEnv 'APP_KEY')) {
        Set-EnvValue $BackendEnv 'APP_KEY' (New-AppKey)
        Say '  APP_KEY générée' '  APP_KEY generated'
    }
}

# --- Docker --------------------------------------------------------------------------------

function Test-DockerReady {
    docker info *> $null
    return ($LASTEXITCODE -eq 0)
}

function Assert-Docker {
    Step 'Vérification de Docker' 'Checking Docker'
    if (-not (Get-Command docker -ErrorAction SilentlyContinue)) {
        Fail 'Docker est introuvable. Installez Docker Desktop : https://www.docker.com/products/docker-desktop/' `
             'Docker was not found. Install Docker Desktop: https://www.docker.com/products/docker-desktop/'
    }
    if (-not (Test-DockerReady)) {
        $desktop = Join-Path $env:ProgramFiles 'Docker\Docker\Docker Desktop.exe'
        if (Test-Path $desktop) {
            Say '  Docker Desktop ne tourne pas : démarrage...' '  Docker Desktop is not running: starting it...'
            Start-Process $desktop
        } else {
            Say '  Démarrez Docker Desktop, le script attend...' '  Start Docker Desktop, the script is waiting...'
        }
        $deadline = (Get-Date).AddMinutes(4)
        while (-not (Test-DockerReady)) {
            if ((Get-Date) -gt $deadline) {
                Fail "Docker ne répond pas. Ouvrez Docker Desktop, attendez « Engine running », puis relancez." `
                     'Docker does not respond. Open Docker Desktop, wait for "Engine running", then try again.'
            }
            Start-Sleep -Seconds 3
        }
    }
    docker compose version *> $null
    if ($LASTEXITCODE -ne 0) {
        Fail 'La commande « docker compose » est absente. Mettez Docker Desktop à jour.' `
             'The "docker compose" command is missing. Update Docker Desktop.'
    }
    Say '  Docker est prêt.' '  Docker is ready.' 'Green'
}

function Test-PortFree([int]$Port) {
    if (Get-Command Get-NetTCPConnection -ErrorAction SilentlyContinue) {
        if (Get-NetTCPConnection -State Listen -LocalPort $Port -ErrorAction SilentlyContinue) { return $false }
    }
    try {
        $listener = New-Object System.Net.Sockets.TcpListener([System.Net.IPAddress]::Any, $Port)
        $listener.Start(); $listener.Stop()
        return $true
    } catch { return $false }
}

function Test-StackRunning {
    $ids = docker compose ps -q --status running 2> $null
    return [bool]($ids)
}

# Choisit un port libre pour chaque service publié quand le port habituel est déjà pris.
function Resolve-Ports {
    if (Test-StackRunning) { return }   # nos propres conteneurs occupent déjà les ports
    Step 'Vérification des ports' 'Checking ports'
    $ports = [ordered]@{ SIGRH_WEB_PORT = 3000; SIGRH_API_PORT = 8000; SIGRH_DB_PORT = 5432; SIGRH_REDIS_PORT = 6379; SIGRH_S3_PORT = 9000 }
    $taken = @{}
    foreach ($key in $ports.Keys) {
        $value = Get-EnvValue $RootEnv $key
        $port = if ($value) { [int]$value } else { $ports[$key] }
        $original = $port
        while (-not (Test-PortFree $port) -or $taken.ContainsKey($port)) { $port++ }
        $taken[$port] = $true
        if ($port -ne $original) {
            Say "  Port $original occupé : $key=$port" "  Port $original in use: $key=$port" 'Yellow'
        }
        if ($port -ne $original -or $value) { Set-EnvValue $RootEnv $key "$port" }
    }
}

function Get-Port([string]$Key, [int]$Default) {
    $value = Get-EnvValue $RootEnv $Key
    if ($value) { return [int]$value } else { return $Default }
}

function Show-Diagnostics {
    Write-Host ''
    docker compose ps -a
    foreach ($service in 'setup', 'storage-init', 'api', 'web') {
        Write-Host ''
        Say "--- Derniers messages de $service ---" "--- Last messages from $service ---" 'Yellow'
        docker compose logs --no-color --tail 40 $service
    }
}

function Start-Sigrh {
    Assert-Docker
    Initialize-EnvFiles
    Resolve-Ports

    Step 'Construction et démarrage (la première fois : 5 à 15 minutes)' `
         'Building and starting (first time: 5 to 15 minutes)'
    docker compose up -d --build --remove-orphans
    if ($LASTEXITCODE -ne 0) {
        Show-Diagnostics
        Fail 'Le démarrage a échoué (voir les messages ci-dessus).' 'Startup failed (see the messages above).'
    }

    $webPort = Get-Port 'SIGRH_WEB_PORT' 3000
    $apiPort = Get-Port 'SIGRH_API_PORT' 8000
    $url = "http://localhost:$webPort/$Locale/login"

    Step "Attente de l'interface" 'Waiting for the web interface'
    $deadline = (Get-Date).AddMinutes(3)
    $ready = $false
    while ((Get-Date) -lt $deadline) {
        try {
            $response = Invoke-WebRequest -Uri $url -UseBasicParsing -TimeoutSec 5
            if ($response.StatusCode -eq 200) { $ready = $true; break }
        } catch { }
        Start-Sleep -Seconds 3
    }
    if (-not $ready) {
        Show-Diagnostics
        Fail "L'interface ne répond pas sur $url." "The web interface does not respond on $url."
    }

    $demo = Get-EnvValue $BackendEnv 'DEMO_PASSWORD'
    if (-not $demo) { $demo = 'Sigrh-Demo-2026!' }
    Write-Host ''
    Say 'SIGRH est démarré.' 'SIGRH is running.' 'Green'
    Write-Host ''
    Say "  Interface        : http://localhost:$webPort" "  Web interface    : http://localhost:$webPort"
    Say "  API              : http://localhost:$apiPort/api/v1/health" "  API              : http://localhost:$apiPort/api/v1/health"
    Write-Host ''
    Say '  Comptes de démonstration :' '  Demo accounts:'
    Say '    admin@sigrh.test   (administrateur national)' '    admin@sigrh.test   (national administrator)'
    Say '    drh@insp.test      (Directeur RH, INSP et COUSP)' '    drh@insp.test      (HR director, INSP and COUSP)'
    Say '    agent@cousp.test   (agent COUSP)' '    agent@cousp.test   (COUSP employee)'
    Say "  Mot de passe     : $demo" "  Password         : $demo"
    Write-Host ''
    Say '  Pour arrêter : double-cliquer sur arreter.bat' '  To stop: double-click arreter.bat'
    Start-Process $url
}

function Stop-Sigrh {
    Assert-Docker
    Step 'Arrêt de SIGRH (les données sont conservées)' 'Stopping SIGRH (data is kept)'
    docker compose stop
    if ($LASTEXITCODE -ne 0) { Fail "L'arrêt a échoué." 'Stopping failed.' }
    Say 'SIGRH est arrêté.' 'SIGRH is stopped.' 'Green'
}

function Update-Sigrh {
    Step 'Mise à jour du code' 'Updating the code'
    if ((Test-Path (Join-Path $Root '.git')) -and (Get-Command git -ErrorAction SilentlyContinue)) {
        git pull --ff-only
        if ($LASTEXITCODE -ne 0) {
            Fail "« git pull » a échoué (modifications locales ?). Voir docs/docker/README.md." `
                 '"git pull" failed (local changes?). See docs/docker/README.md.'
        }
    } else {
        Say "  Ce dossier n'est pas un clone Git : téléchargez la nouvelle version (ZIP) et remplacez les fichiers, en gardant .env et backend\.env." `
            '  This folder is not a Git clone: download the new version (ZIP) and replace the files, keeping .env and backend\.env.' 'Yellow'
    }
    Start-Sigrh
}

function Reset-Sigrh {
    Assert-Docker
    Write-Host ''
    Say 'ATTENTION : toutes les données SIGRH de ce PC (base, documents) seront effacées.' `
        'WARNING: all SIGRH data on this PC (database, documents) will be erased.' 'Red'
    $word = if ($IsFrench) { 'OUI' } else { 'YES' }
    $answer = Read-Host $(if ($IsFrench) { "Tapez $word pour confirmer" } else { "Type $word to confirm" })
    if ($answer -cne $word) { Say 'Annulé.' 'Cancelled.' 'Yellow'; return }
    docker compose down -v --remove-orphans
    if ($LASTEXITCODE -ne 0) { Fail 'La suppression a échoué.' 'Removal failed.' }
    Say 'Données effacées. Redémarrage sur une base neuve...' 'Data erased. Restarting on a fresh database...' 'Green'
    Start-Sigrh
}

switch ($Action) {
    'start'  { Start-Sigrh }
    'stop'   { Stop-Sigrh }
    'update' { Update-Sigrh }
    'reset'  { Reset-Sigrh }
    'status' { Assert-Docker; docker compose ps -a }
    'logs'   { Assert-Docker; docker compose logs -f --tail 100 }
}
