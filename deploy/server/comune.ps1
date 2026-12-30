# Parti comuni agli script del server. Non si avvia da solo.
$ErrorActionPreference = 'Stop'
Set-StrictMode -Version 2

$Servizio = 'SneakerWeb'
$Attivita = 'Sneaker coda', 'Sneaker backup', 'Sneaker pulizia stampe'

# Sigle e non nomi: su Windows in italiano "LOCAL SERVICE" si chiama in un altro modo.
$ServizioLocale = '*S-1-5-19'
$Amministratori = '*S-1-5-32-544'
$Sistema = '*S-1-5-18'

function Scrivi-Passo([string] $Testo) { Write-Host "`n== $Testo" -ForegroundColor Cyan }
function Scrivi-Bene([string] $Testo) { Write-Host "   OK  $Testo" -ForegroundColor Green }
function Scrivi-Male([string] $Testo) { Write-Host "   NO  $Testo" -ForegroundColor Red }
function Scrivi-Nota([string] $Testo) { Write-Host "   $Testo" -ForegroundColor Yellow }

function Richiedi-Amministratore {
    $utente = New-Object Security.Principal.WindowsPrincipal([Security.Principal.WindowsIdentity]::GetCurrent())

    if (-not $utente.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
        throw 'Apri PowerShell con "Esegui come amministratore" e riprova.'
    }
}

# Avvia un programma e si ferma se non riesce.
function Esegui([string] $Programma, [string[]] $Argomenti) {
    & $Programma @Argomenti

    if ($LASTEXITCODE -ne 0) {
        throw "Non riuscito: $Programma $($Argomenti -join ' ')"
    }
}

function Artisan([string] $Radice, [string[]] $Argomenti) {
    Push-Location (Join-Path $Radice 'app')

    try {
        Esegui (Join-Path $Radice 'php/php.exe') (@('artisan') + $Argomenti)
    } finally {
        Pop-Location
    }
}

# Senza BOM: PHP, Apache e MySQL non lo vogliono.
function Scrivi-File([string] $Percorso, [string] $Testo) {
    [IO.File]::WriteAllText($Percorso, $Testo, (New-Object Text.UTF8Encoding($false)))
}

function Leggi-File([string] $Percorso) {
    return [IO.File]::ReadAllText($Percorso)
}

# Cambia una riga NOME=valore nel file .env.
function Imposta-Env([string] $File, [string] $Nome, [string] $Valore) {
    $testo = Leggi-File $File
    $riga = "$Nome=$Valore"
    $modello = '(?m)^' + [regex]::Escape($Nome) + '=[^\r\n]*'

    if ([regex]::IsMatch($testo, $modello)) {
        $testo = [regex]::Replace($testo, $modello, $riga.Replace('$', '$$'))
    } else {
        $testo = $testo.TrimEnd() + "`r`n$riga`r`n"
    }

    Scrivi-File $File $testo
}

function Leggi-Env([string] $File, [string] $Nome) {
    $trovato = [regex]::Match((Leggi-File $File), '(?m)^' + [regex]::Escape($Nome) + '=([^\r\n]*)')

    if ($trovato.Success) { return $trovato.Groups[1].Value.Trim('"') }

    return ''
}

# Tutto è chiuso agli altri utenti del PC. L'app può leggere, e scrivere solo dove serve.
function Imposta-Permessi([string] $Radice) {
    Esegui 'icacls.exe' @($Radice, '/inheritance:r', '/grant:r', "${Amministratori}:(OI)(CI)F", "${Sistema}:(OI)(CI)F", "${ServizioLocale}:(OI)(CI)RX", '/Q')

    foreach ($cartella in 'app/storage', 'app/bootstrap/cache', 'backup', 'log') {
        $percorso = Join-Path $Radice $cartella
        New-Item -ItemType Directory -Force $percorso | Out-Null
        Esegui 'icacls.exe' @($percorso, '/grant', "${ServizioLocale}:(OI)(CI)M", '/T', '/Q')
    }
}

function Ferma-Tutto {
    foreach ($nome in $Attivita) {
        if (Get-ScheduledTask -TaskName $nome -ErrorAction SilentlyContinue) {
            Disable-ScheduledTask -TaskName $nome | Out-Null
            Stop-ScheduledTask -TaskName $nome
        }
    }

    if (Get-Service $Servizio -ErrorAction SilentlyContinue) {
        Stop-Service $Servizio
    }

    # Un attimo perché Windows lasci i file.
    Start-Sleep -Seconds 3
}

function Avvia-Tutto {
    Start-Service $Servizio

    foreach ($nome in $Attivita) {
        if (Get-ScheduledTask -TaskName $nome -ErrorAction SilentlyContinue) {
            Enable-ScheduledTask -TaskName $nome | Out-Null
        }
    }

    Start-ScheduledTask -TaskName 'Sneaker coda'
}

function Prepara-Cache([string] $Radice) {
    Artisan $Radice @('optimize:clear', '--except=cache')
    Artisan $Radice @('optimize')
}
