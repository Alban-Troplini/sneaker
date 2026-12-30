<#
Prepara il server del negozio. Si può ripetere: ciò che c'è già resta com'è.
Prima vanno copiati PHP, Apache e l'app in C:\sneaker e installato MySQL: i
passi sono in ISTRUZIONI-SERVER.md.
#>
param(
    [string] $Indirizzo = '192.168.1.10',
    [string] $Radice = 'C:\sneaker',
    [string] $MySql = 'C:\Program Files\MySQL\MySQL Server 8.4',
    [string] $CartellaStampa = 'C:\scontrini'
)

. (Join-Path $PSScriptRoot 'comune.ps1')
Richiedi-Amministratore
Set-Location $Radice

$app = Join-Path $Radice 'app'
$php = Join-Path $Radice 'php'
$apache = Join-Path $Radice 'apache'
$modelli = Join-Path $PSScriptRoot 'modelli'
$barre = $Radice.Replace('\', '/')

Scrivi-Passo 'Controllo che ci sia tutto'
$richiesti = @{
    (Join-Path $php 'php.exe') = 'PHP'
    (Join-Path $php 'php8apache2_4.dll') = 'PHP nella versione "Thread Safe"'
    (Join-Path $php 'cacert.pem') = 'i certificati di internet (cacert.pem)'
    (Join-Path $apache 'bin\httpd.exe') = 'Apache'
    (Join-Path $app 'artisan') = "l'app"
    (Join-Path $MySql 'bin\mysqldump.exe') = 'MySQL'
}

foreach ($file in $richiesti.Keys) {
    if (-not (Test-Path $file)) { throw "Manca $($richiesti[$file]): non trovo $file" }
}

# Se un altro programma usa già le porte, il server web non parte.
foreach ($porta in 80, 443) {
    $altro = Get-NetTCPConnection -State Listen -LocalPort $porta -ErrorAction SilentlyContinue | Select-Object -First 1

    if ($altro) {
        $nome = (Get-Process -Id $altro.OwningProcess).ProcessName
        if ($nome -ne 'httpd' -or -not (Get-Service $Servizio -ErrorAction SilentlyContinue)) { throw "La porta $porta è già usata da ${nome}: chiudilo o toglilo (di solito Herd, XAMPP o IIS)." }
    }
}

Scrivi-Bene 'Programmi presenti'

Scrivi-Passo 'File di configurazione'
$fileEnv = Join-Path $app '.env'

if (-not (Test-Path $fileEnv)) { Copy-Item (Join-Path $modelli 'server.env') $fileEnv }

Imposta-Env $fileEnv 'APP_URL' "https://$Indirizzo"
Imposta-Env $fileEnv 'MYSQL_BIN' ('"' + $MySql.Replace('\', '/') + '/bin"')
Imposta-Env $fileEnv 'BACKUP_FOLDER' "$barre/backup"
Scrivi-File (Join-Path $php 'php.ini') (Leggi-File (Join-Path $modelli 'php.ini')).Replace('@RADICE@', $barre)

$soloWindows = @"
LoadModule php_module "$barre/php/php8apache2_4.dll"
PHPIniDir "$barre/php"
ThreadsPerChild 64
ThreadStackSize 8388608
AcceptFilter http none
AcceptFilter https none
"@
$conf = (Leggi-File (Join-Path $modelli 'httpd.conf')).Replace('@RADICE@', $barre).Replace('@INDIRIZZO@', $Indirizzo)
$conf = $conf.Replace('@SOLO_WINDOWS@', $soloWindows).Replace('@ROTATELOGS@', "$barre/apache/bin/rotatelogs.exe")
Scrivi-File (Join-Path $apache 'conf\sneaker.conf') $conf

foreach ($cartella in 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs', 'app/private/products') {
    New-Item -ItemType Directory -Force (Join-Path $app "storage/$cartella") | Out-Null
}
Scrivi-Bene 'Fatto'

Scrivi-Passo 'MySQL: solo da questo computer, e parte da solo'
$servizioMySql = Get-Service 'MySQL*' | Select-Object -First 1
if (-not $servizioMySql) { throw 'Il servizio di MySQL non esiste: ripeti MySQL Configurator.' }
$myIni = 'C:\ProgramData\MySQL\MySQL Server 8.4\my.ini'
if (-not (Test-Path $myIni)) { throw "Non trovo $myIni." }
$testo = Leggi-File $myIni

if (-not $testo.Contains('# Negozio')) {
    $righe = "[mysqld]`r`n# Negozio`r`nbind-address=127.0.0.1`r`nmysqlx=OFF`r`ndisable-log-bin`r`ninnodb-buffer-pool-size=1G`r`n"
    Copy-Item $myIni "$myIni.prima" -Force
    # In fondo: se un'opzione compare due volte, MySQL usa l'ultima.
    Scrivi-File $myIni ($testo.TrimEnd() + "`r`n`r`n" + $righe)
    Restart-Service $servizioMySql.Name
}

Set-Service $servizioMySql.Name -StartupType Automatic
Esegui 'sc.exe' @('failure', $servizioMySql.Name, 'reset=', '86400', 'actions=', 'restart/10000/restart/30000/restart/60000')
Scrivi-Bene $servizioMySql.Name

Scrivi-Passo 'Database, utente e password dei backup'
Artisan $Radice @('config:clear')
Artisan $Radice @('app:install')

Scrivi-Passo 'Certificato HTTPS'
if (Test-Path (Join-Path $Radice 'certificati/server.crt')) {
    Scrivi-Bene 'Esiste già. Per rinnovarlo o cambiare indirizzo: rinnova-certificato.ps1'
} else {
    Artisan $Radice @('app:certificate', (Join-Path $Radice 'certificati'), $Indirizzo)
}

Scrivi-Passo 'Cartella di stampa'
New-Item -ItemType Directory -Force $CartellaStampa | Out-Null
# Contiene fatture con i dati dei clienti: non la deve aprire chiunque.
Esegui 'icacls.exe' @($CartellaStampa, '/inheritance:r', '/grant:r', "${Amministratori}:(OI)(CI)F", "${Sistema}:(OI)(CI)F", "${ServizioLocale}:(OI)(CI)M", '/Q')

if ((Read-Host '   Il programma di stampa sta su un altro PC? (s/n)') -eq 's') {
    if (-not (Get-LocalUser 'stampa' -ErrorAction SilentlyContinue)) {
        $parola = Read-Host '   Scegli una password per l''utente "stampa"; servirà una volta sul PC che stampa' -AsSecureString
        New-LocalUser 'stampa' -Password $parola -PasswordNeverExpires -UserMayNotChangePassword -Description 'Solo per la cartella di stampa' | Out-Null
    }

    Esegui 'icacls.exe' @($CartellaStampa, '/grant', 'stampa:(OI)(CI)M', '/Q')
    if (-not (Get-SmbShare 'scontrini' -ErrorAction SilentlyContinue)) {
        New-SmbShare -Name 'scontrini' -Path $CartellaStampa -ChangeAccess 'stampa' | Out-Null
    }
    Scrivi-Bene "Dal PC che stampa: \\$Indirizzo\scontrini con utente $env:COMPUTERNAME\stampa"
}

Scrivi-Passo 'Permessi e cache'
Imposta-Permessi $Radice
Prepara-Cache $Radice

Scrivi-Passo 'Server web come servizio di Windows'
$httpd = Join-Path $apache 'bin\httpd.exe'
$confApache = Join-Path $apache 'conf\sneaker.conf'
Esegui $httpd @('-t', '-f', $confApache)

if (-not (Get-Service $Servizio -ErrorAction SilentlyContinue)) {
    Esegui $httpd @('-k', 'install', '-n', $Servizio, '-f', $confApache)
}

# Un utente di Windows con pochi permessi e senza password da rinnovare.
Esegui 'sc.exe' @('config', $Servizio, 'obj=', 'NT AUTHORITY\LocalService', 'start=', 'auto')
Esegui 'sc.exe' @('failure', $Servizio, 'reset=', '86400', 'actions=', 'restart/5000/restart/30000/restart/60000')
Restart-Service $Servizio
Scrivi-Bene $Servizio

Scrivi-Passo 'Attività pianificate'
$chi = New-ScheduledTaskPrincipal -UserId 'S-1-5-19' -LogonType ServiceAccount
# Se il PC era spento all'ora giusta, l'attività parte appena si riaccende.
$comuni = @{ AllowStartIfOnBatteries = $true; DontStopIfGoingOnBatteries = $true; StartWhenAvailable = $true; MultipleInstances = 'IgnoreNew' }

function Registra([string] $Nome, [string] $Comando, $Quando, $Regole) {
    $azione = New-ScheduledTaskAction -Execute (Join-Path $php 'php.exe') -Argument "artisan $Comando" -WorkingDirectory $app
    Register-ScheduledTask -TaskName $Nome -Action $azione -Trigger $Quando -Settings $Regole -Principal $chi -Force | Out-Null
    Scrivi-Bene $Nome
}

$ogniMinuto = New-ScheduledTaskTrigger -Once -At (Get-Date).Date -RepetitionInterval (New-TimeSpan -Minutes 1)
Registra 'Sneaker coda' 'queue:work --max-time=3600' $ogniMinuto (New-ScheduledTaskSettingsSet @comuni -ExecutionTimeLimit ([TimeSpan]::Zero))
$breve = New-ScheduledTaskSettingsSet @comuni -ExecutionTimeLimit (New-TimeSpan -Hours 1)
Registra 'Sneaker backup' 'app:backup' @((New-ScheduledTaskTrigger -Daily -At '13:30'), (New-ScheduledTaskTrigger -Daily -At '20:45')) $breve
Registra 'Sneaker pulizia stampe' 'app:clean-prints' (New-ScheduledTaskTrigger -Daily -At '14:00') $breve

Scrivi-Passo 'Firewall'
Get-NetFirewallRule -Group 'Sneaker' -ErrorAction SilentlyContinue | Remove-NetFirewallRule
New-NetFirewallRule -Group 'Sneaker' -DisplayName 'Sneaker: app dalla rete interna' -Direction Inbound -Action Allow -Protocol TCP -LocalPort 80, 443 -RemoteAddress LocalSubnet | Out-Null
New-NetFirewallRule -Group 'Sneaker' -DisplayName 'Sneaker: cartella di stampa' -Direction Inbound -Action Allow -Protocol TCP -LocalPort 445 -RemoteAddress LocalSubnet | Out-Null
New-NetFirewallRule -Group 'Sneaker' -DisplayName 'Sneaker: MySQL chiuso' -Direction Inbound -Action Block -Protocol TCP -LocalPort 3306, 33060 | Out-Null

# Verso internet l'app può solo inviare email (porte 465 e 587). Il resto di Windows non cambia.
$internet = '1.0.0.0-9.255.255.255', '11.0.0.0-126.255.255.255', '128.0.0.0-172.15.255.255', '172.32.0.0-192.167.255.255', '192.169.0.0-223.255.255.255', '2000::/3'

foreach ($programma in $httpd, (Join-Path $php 'php.exe')) {
    $nome = Split-Path $programma -Leaf
    New-NetFirewallRule -Group 'Sneaker' -DisplayName "Sneaker: $nome verso internet solo per le email" -Direction Outbound -Action Block -Program $programma -Protocol TCP -RemotePort '1-464', '466-586', '588-65535' -RemoteAddress $internet | Out-Null
}
Scrivi-Bene 'Regole scritte'

Scrivi-Passo 'Il PC non va in sospensione'
Esegui 'powercfg.exe' @('/change', 'standby-timeout-ac', '0')
# Toglie anche l'avvio rapido, che dopo uno spegnimento non fa ripartire tutto da capo.
Esegui 'powercfg.exe' @('/hibernate', 'off')
Scrivi-Bene 'Fatto'

& (Join-Path $PSScriptRoot 'controlla.ps1') -Radice $Radice
