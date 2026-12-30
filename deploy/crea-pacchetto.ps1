<#
Sul PC di sviluppo: crea il file da portare sul server. Sul server non servono
Git, Composer e Node.
    powershell -ExecutionPolicy Bypass -File deploy\crea-pacchetto.ps1
#>
param([string] $Destinazione = (Join-Path ([Environment]::GetFolderPath('Desktop')) 'pacchetti-sneaker'))

. (Join-Path $PSScriptRoot 'server/comune.ps1')
$progetto = Split-Path $PSScriptRoot
Set-Location $progetto

if (git status --porcelain) { throw 'Ci sono modifiche non salvate in Git: fai prima il commit.' }

$versione = (git rev-parse --short HEAD).Trim()
$lavoro = Join-Path ([IO.Path]::GetTempPath()) "sneaker-$versione"
$pacchetto = Join-Path $Destinazione "sneaker-$versione.zip"
if (Test-Path $lavoro) { Remove-Item $lavoro -Recurse -Force }
New-Item -ItemType Directory -Force $lavoro, $Destinazione | Out-Null

try {
    Scrivi-Passo "Versione $versione"
    # Solo ciò che è in Git: il file .env e i dati di prova non possono finirci dentro.
    Esegui 'git' @('archive', '--format=zip', "--output=$lavoro.zip", 'HEAD')
    Esegui 'tar' @('-xf', "$lavoro.zip", '-C', $lavoro)
    Set-Location $lavoro

    Scrivi-Passo 'Librerie PHP'
    Esegui 'composer' @('install', '--no-dev', '--optimize-autoloader', '--no-interaction', '--no-progress')

    Scrivi-Passo 'Schermate'
    Esegui 'npm.cmd' @('ci', '--no-audit', '--no-fund')
    Esegui 'npm.cmd' @('run', 'build')

    Scrivi-Passo 'Pacchetto'
    foreach ($nome in 'node_modules', 'storage', 'tests', '.github', '.env') {
        if (Test-Path $nome) { Remove-Item $nome -Recurse -Force }
    }
    Get-ChildItem 'bootstrap/cache' -Filter '*.php' | Remove-Item -Force
    Scrivi-File (Join-Path $lavoro 'VERSIONE.txt') "Versione $versione del $(Get-Date -Format 'dd/MM/yyyy HH:mm')"

    if (Test-Path $pacchetto) { Remove-Item $pacchetto }
    Esegui 'tar' (@('-a', '-cf', $pacchetto) + (Get-ChildItem -Name -Force))
} finally {
    Set-Location $progetto
    Remove-Item $lavoro, "$lavoro.zip" -Recurse -Force -ErrorAction SilentlyContinue
}

Scrivi-Bene "Pronto: $pacchetto"
