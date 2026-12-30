<#
Rimette la versione dell'app che c'era prima dell'ultimo aggiornamento.
Il database è un passo a parte, scritto alla fine.
#>
param([string] $Radice = 'C:\sneaker')

. (Join-Path $PSScriptRoot 'comune.ps1')
Richiedi-Amministratore
Set-Location $Radice

$app = Join-Path $Radice 'app'
$precedente = Join-Path $Radice 'app-precedente'
$scartata = Join-Path $Radice 'app-scartata'
$nuova = Join-Path $Radice 'app-nuova'

if (-not (Test-Path $precedente) -and -not (Test-Path (Join-Path $nuova 'storage'))) { throw 'Non c''è una versione precedente: non ho cambiato niente.' }

Scrivi-Passo 'Fermo il server'
Ferma-Tutto

# Se l'aggiornamento si è interrotto a metà, foto e log possono essere in tre posti.
$dati = @($app, $nuova, $precedente) | ForEach-Object { Join-Path $_ 'storage' } | Where-Object { Test-Path $_ } | Select-Object -First 1
if (-not $dati) { throw 'Non trovo la cartella storage con le foto: fermati e chiedi aiuto, non cancellare niente.' }

Scrivi-Passo 'Rimetto la versione di prima'
if (Test-Path $precedente) {
    $dove = Join-Path $precedente 'storage'
    if ($dati -ne $dove) { Move-Item $dati $dove }

    if (Test-Path $scartata) { Remove-Item $scartata -Recurse -Force }
    if (Test-Path $app) { Move-Item $app $scartata }
    Move-Item $precedente $app
} elseif ($dati -ne (Join-Path $app 'storage')) {
    # Interrotto prima di cambiare nome alle cartelle.
    Move-Item $dati (Join-Path $app 'storage')
}

Prepara-Cache $Radice
Imposta-Permessi $Radice
Avvia-Tutto
Scrivi-Bene (Leggi-File (Join-Path $app 'VERSIONE.txt')).Trim()

Scrivi-Nota 'Se l''aggiornamento aveva cambiato il database, la versione di prima può dare errori.'
Scrivi-Nota 'In quel caso ripristina il backup fatto prima dell''aggiornamento: php artisan app:restore'
