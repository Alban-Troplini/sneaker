<#
Rinnova il certificato del server, o lo rifà per un indirizzo nuovo. Prima
rimetti autorita-negozio.key in C:\sneaker\certificati. Sui dispositivi non
cambia niente.
#>
param(
    [string] $Indirizzo = '',
    [string] $Radice = 'C:\sneaker'
)

. (Join-Path $PSScriptRoot 'comune.ps1')
Richiedi-Amministratore

$fileEnv = Join-Path $Radice 'app/.env'
$vecchio = (Leggi-Env $fileEnv 'APP_URL').Replace('https://', '')
if ($Indirizzo -eq '') { $Indirizzo = $vecchio }

Artisan $Radice @('app:certificate', (Join-Path $Radice 'certificati'), $Indirizzo)

if ($Indirizzo -ne $vecchio) {
    Imposta-Env $fileEnv 'APP_URL' "https://$Indirizzo"
    $conf = Join-Path $Radice 'apache/conf/sneaker.conf'
    Scrivi-File $conf (Leggi-File $conf).Replace("""$vecchio""", """$Indirizzo""")
    Artisan $Radice @('config:cache')
}

Imposta-Permessi $Radice
Restart-Service $Servizio
Scrivi-Bene "Pronto. Riporta autorita-negozio.key sulla chiavetta di casa e toglila dal server."
