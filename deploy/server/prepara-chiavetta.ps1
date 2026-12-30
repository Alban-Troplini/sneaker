<#
Prepara una chiavetta o un disco USB per la copia dei backup.
    powershell -ExecutionPolicy Bypass -File ...\prepara-chiavetta.ps1 -Lettera E
#>
param(
    [Parameter(Mandatory = $true)] [ValidatePattern('^[D-Zd-z]$')] [string] $Lettera,
    [string] $Radice = 'C:\sneaker'
)

. (Join-Path $PSScriptRoot 'comune.ps1')
Richiedi-Amministratore

$cartella = "$($Lettera.ToUpper()):\sneaker-backup"
New-Item -ItemType Directory -Force $cartella | Out-Null

# Le chiavette in exFAT non hanno permessi: lì icacls non serve e può dare errore.
if ((Get-Volume -DriveLetter $Lettera).FileSystem -eq 'NTFS') {
    Esegui 'icacls.exe' @($cartella, '/grant', "${ServizioLocale}:(OI)(CI)M", '/Q')
}

$fileEnv = Join-Path $Radice 'app/.env'
$copie = @((Leggi-Env $fileEnv 'BACKUP_COPIES').Split(',') | Where-Object { $_ })
$scritta = $cartella.Replace('\', '/')

if ($copie -notcontains $scritta) {
    Imposta-Env $fileEnv 'BACKUP_COPIES' (($copie + $scritta) -join ',')
}

Artisan $Radice @('config:cache')
Start-ScheduledTask -TaskName 'Sneaker backup'
Scrivi-Bene "Pronta. Tra un minuto controlla che in $cartella ci sia un file .zip."
