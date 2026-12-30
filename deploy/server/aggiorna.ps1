<#
Porta sul server una nuova versione. Va fatto a negozio chiuso, con le casse chiuse.
    powershell -ExecutionPolicy Bypass -File C:\sneaker\app\deploy\server\aggiorna.ps1 E:\sneaker-abc1234.zip
#>
param(
    [Parameter(Mandatory = $true)] [string] $Pacchetto,
    [string] $Radice = 'C:\sneaker'
)

. (Join-Path $PSScriptRoot 'comune.ps1')
Richiedi-Amministratore

$Pacchetto = (Resolve-Path $Pacchetto).Path
# Una cartella aperta non si può rinominare: si lavora da fuori.
Set-Location $Radice

$app = Join-Path $Radice 'app'
$nuova = Join-Path $Radice 'app-nuova'
$precedente = Join-Path $Radice 'app-precedente'

Scrivi-Passo '1. Apro il pacchetto'
if (Test-Path $nuova) { Remove-Item $nuova -Recurse -Force }
New-Item -ItemType Directory $nuova | Out-Null
Esegui 'tar.exe' @('-xf', $Pacchetto, '-C', $nuova)

foreach ($file in 'artisan', 'vendor/autoload.php', 'public/build/manifest.json', 'VERSIONE.txt') {
    if (-not (Test-Path (Join-Path $nuova $file))) { throw "Il pacchetto non è completo: manca $file. Non ho cambiato niente." }
}
if (Test-Path (Join-Path $nuova 'storage')) { throw 'Il pacchetto contiene la cartella storage: non è un pacchetto giusto. Non ho cambiato niente.' }
Scrivi-Bene (Leggi-File (Join-Path $nuova 'VERSIONE.txt')).Trim()

Scrivi-Passo '2. Backup di com''è adesso'
Artisan $Radice @('app:backup')

Scrivi-Passo '3. Fermo il server'
Ferma-Tutto

try {
    Scrivi-Passo '4. Cambio versione'
    if (Test-Path $precedente) { Remove-Item $precedente -Recurse -Force }
    Copy-Item (Join-Path $app '.env') (Join-Path $nuova '.env')
    # Foto, log e stato dei backup passano alla versione nuova.
    Move-Item (Join-Path $app 'storage') (Join-Path $nuova 'storage')
    Move-Item $app $precedente
    Move-Item $nuova $app

    Scrivi-Passo '5. Aggiorno il database'
    Artisan $Radice @('app:migrate')

    Scrivi-Passo '6. Preparo la cache e i permessi'
    Prepara-Cache $Radice
    Imposta-Permessi $Radice

    Scrivi-Passo '7. Riavvio il server'
    Avvia-Tutto
} catch {
    Scrivi-Male $_.Exception.Message
    Scrivi-Nota 'Il server è fermo. Per tornare alla versione di prima avvia torna-indietro.ps1 da C:\sneaker\app-precedente\deploy\server (o da C:\sneaker\app\deploy\server se la prima non esiste).'
    exit 1
}

& (Join-Path $app 'deploy/server/controlla.ps1') -Radice $Radice
Scrivi-Nota 'Prova subito: accesso, una ricerca articolo, una ristampa. Se qualcosa non va: torna-indietro.ps1'
