<#
Dice cosa va e cosa no sul server. Non cambia niente: si può avviare sempre.
#>
param([string] $Radice = 'C:\sneaker')

. (Join-Path $PSScriptRoot 'comune.ps1')
Richiedi-Amministratore

$fileEnv = Join-Path $Radice 'app/.env'
$indirizzo = Leggi-Env $fileEnv 'APP_URL'
$script:guasti = 0

function Prova([string] $Nome, [scriptblock] $Controllo, [string] $Rimedio) {
    $riuscito = $false

    try { $riuscito = [bool] (& $Controllo) } catch { $Rimedio = "$Rimedio ($($_.Exception.Message))" }

    if ($riuscito) { Scrivi-Bene $Nome } else { $script:guasti++; Scrivi-Male $Nome; Scrivi-Nota $Rimedio }
}

Scrivi-Passo "Controllo del server $indirizzo"
Prova 'MySQL è acceso' { (Get-Service 'MySQL*' | Select-Object -First 1).Status -eq 'Running' } 'Riavvia il PC. Se resta spento, guarda "MySQL non parte" nelle istruzioni.'
Prova 'Il server web è acceso' { (Get-Service $Servizio).Status -eq 'Running' } 'Avvia: Start-Service SneakerWeb. Il motivo è in C:\sneaker\log\apache-errori.log'
Prova "L'app risponde in HTTPS" { [int] (& curl.exe -s -o NUL -w '%{http_code}' --ssl-no-revoke --cacert (Join-Path $Radice 'certificati/autorita-negozio.crt') "$indirizzo/up") -eq 200 } "L'app non risponde o il certificato non vale per questo indirizzo."

foreach ($nome in $Attivita) {
    Prova "Attività '$nome'" {
        $compito = Get-ScheduledTask -TaskName $nome
        $esito = ($compito | Get-ScheduledTaskInfo).LastTaskResult
        # 267009: in corso. 267011: non ancora partita.
        $compito.State -ne 'Disabled' -and $esito -in 0, 267009, 267011
    } "Ultimo avvio non riuscito o attività spenta: ripeti installa.ps1."
}

Prova 'Spazio sul disco (almeno 10 GB)' { (Get-PSDrive (Split-Path $Radice -Qualifier).TrimEnd(':')).Free -gt 10GB } 'Libera spazio: senza, MySQL e backup si fermano.'
Prova 'Una chiavetta dei backup è collegata' { @((Leggi-Env $fileEnv 'BACKUP_COPIES').Split(',') | Where-Object { $_ -and (Test-Path $_) }).Count -gt 0 } 'Collega la chiavetta, o preparala con prepara-chiavetta.ps1.'
Prova 'MySQL non si vede dalla rete' { -not (Get-NetTCPConnection -State Listen -LocalPort 3306, 33060 -ErrorAction SilentlyContinue | Where-Object { $_.LocalAddress -notin '127.0.0.1', '::1' }) } 'Ripeti installa.ps1.'
Prova 'Gli errori non si mostrano agli utenti' { (Leggi-Env $fileEnv 'APP_DEBUG') -eq 'false' -and (Leggi-Env $fileEnv 'APP_ENV') -eq 'production' } 'Nel file .env: APP_ENV=production e APP_DEBUG=false, poi php artisan config:cache.'
Prova "La chiave dell'autorità non è sul server" { -not (Test-Path (Join-Path $Radice 'certificati/autorita-negozio.key')) } 'Spostala sulla chiavetta che tieni a casa.'
Prova 'Il disco è cifrato con BitLocker' { (Get-BitLockerVolume -MountPoint (Split-Path $Radice -Qualifier)).ProtectionStatus -eq 'On' } 'Su Windows Pro: Impostazioni, Privacy e sicurezza, Crittografia dispositivo. Conserva la chiave di recupero.'

Scrivi-Passo 'Conti del negozio'
try { Artisan $Radice @('app:check-data') } catch { $script:guasti++ }

$scadenza = (New-Object Security.Cryptography.X509Certificates.X509Certificate2((Join-Path $Radice 'certificati/server.crt'))).NotAfter
Write-Host "`nIl certificato scade il $($scadenza.ToString('dd/MM/yyyy'))."

if ($script:guasti -eq 0) { Scrivi-Bene 'Tutto a posto.' } else { Scrivi-Male "Cose da sistemare: $($script:guasti)" }
