# Istruzioni del server

Per chi gestisce il negozio, non per un tecnico. La lista delle prove è in [PROVA-GENERALE.md](PROVA-GENERALE.md).

## Le cose da non perdere

Scrivile su carta e tienile **fuori dal negozio**. Non fotografarle, non inviarle in chat.

| Cosa                                                 | A cosa serve                         | Se si perde                                      |
| ---------------------------------------------------- | ------------------------------------ | ------------------------------------------------ |
| Password dei backup                                  | Aprire i backup                      | I backup non si aprono più                       |
| Password di `root` di MySQL                          | Aggiornare e ripristinare            | Va reimpostata da un tecnico                     |
| Password dell'autorità e file `autorita-negozio.key` | Rinnovare il certificato             | Va rifatto e reinstallato su tutti i dispositivi |
| Chiave di recupero di BitLocker                      | Aprire il disco se Windows la chiede | I dati sul disco sono persi                      |

La chiave dell'app (`APP_KEY`) è già dentro ogni backup.

## Come è fatto

Tutto sta in `C:\sneaker`: `app` (il programma), `php`, `apache`, `certificati`, `backup`, `log`. La cartella di stampa è `C:\scontrini`. Il database lo tiene MySQL.

- **Apache** mostra l'app ed esegue PHP. È un servizio di Windows: parte da solo, anche senza fare l'accesso.
- **MySQL** è un altro servizio, raggiungibile solo dal server stesso.
- **Tre attività pianificate**: coda delle email (sempre accesa), backup (13:30 e 20:45), pulizia delle stampe (14:00). Se il PC era spento, partono quando si riaccende.
- Apache e attività girano con l'utente di Windows "Servizio locale": ha pochi permessi e nessuna password che scade. Può scrivere solo in `app\storage`, `app\bootstrap\cache`, `backup`, `log` e nella cartella di stampa.
- L'app entra in MySQL con l'utente `sneaker`, che legge e scrive righe ma non può cambiare o eliminare tabelle.

Herd e XAMPP non vanno usati sul server: sono fatti per sviluppare. Se ci sono, disinstallali, perché occupano le stesse porte.

**Come si scrivono i comandi.** Cerca "PowerShell" nel menu Start, tasto destro, _Esegui come amministratore_. Poi, per i comandi `artisan`:

```
cd C:\sneaker\app
C:\sneaker\php\php.exe artisan app:check-data
```

## 1. Installazione

### Prima, sul router e su Windows

1. Dai al server un indirizzo fisso: nel router, "prenotazione DHCP", per esempio `192.168.1.10`.
2. Non aprire nessuna porta verso internet ("port forwarding") e spegni UPnP.
3. Crea un Wi-Fi separato per i clienti. Quello del negozio non si dà a nessuno.
4. In Windows, _Rete_: scegli profilo **Privata**.
5. In _Windows Update_, orario di attività 7:00-22:00, così non si riavvia mentre vendi.
6. Attiva _Crittografia dispositivo_ (BitLocker) e conserva la chiave di recupero.
7. Nel BIOS, se c'è, attiva "Restore on AC power loss": dopo una mancanza di corrente il PC si riaccende da solo.

### Programmi da scaricare

1. **Visual C++ Redistributable x64**, dal sito Microsoft.
2. **PHP 8.4 "VS17 x64 Thread Safe"** (zip) da windows.php.net. Estrai in `C:\sneaker\php`. Deve esserci `C:\sneaker\php\php8apache2_4.dll`: se manca, hai preso "Non Thread Safe".
3. **Apache 2.4 Win64** (zip) da apachelounge.com. Copia il contenuto della cartella `Apache24` in `C:\sneaker\apache`.
4. **cacert.pem** da curl.se/docs/caextract.html, in `C:\sneaker\php`.
5. **MySQL Server 8.4 LTS** (msi) da dev.mysql.com. In MySQL Configurator: _Development Computer_ o _Server_, porta 3306, **togli** la spunta a "Open Windows Firewall port", una password lunga per `root`, avvio automatico come servizio.

### L'app

1. Sul PC di sviluppo: `powershell -ExecutionPolicy Bypass -File deploy\crea-pacchetto.ps1`. Il file nasce sul Desktop, in `pacchetti-sneaker`.
2. Copialo sul server con una chiavetta ed estrailo in `C:\sneaker\app`. Dentro `app` deve esserci subito il file `artisan`.
3. Sul server, in PowerShell come amministratore:

```
powershell -ExecutionPolicy Bypass -File C:\sneaker\app\deploy\server\installa.ps1 -Indirizzo 192.168.1.10
```

Chiede la password di `root`, ti mostra quella dei backup da scrivere su carta, ti fa scegliere quella dell'autorità e chiede se il programma di stampa sta su un altro PC. Alla fine controlla tutto. Si può ripetere senza danni.

4. Crea il tuo accesso (almeno 12 caratteri con maiuscole, minuscole, numeri e simboli):

```
cd C:\sneaker\app
C:\sneaker\php\php.exe artisan app:admin tua@email.it
```

5. Copia `C:\sneaker\certificati\autorita-negozio.key` su una chiavetta da tenere a casa, poi toglila dal server.
6. Prepara la chiavetta dei backup, vedi [Backup](#3-backup).
7. Entra nell'app e scrivi in **Impostazioni** azienda, cartella di stampa e casella email; in **Stampanti** i formati veri; in **Utenti** i venditori, con PIN di 6 cifre.

### Il PC che stampa

Se la console app gira su un altro PC, lì apri una volta `\\192.168.1.10\scontrini`, scrivi l'utente e la password scelti durante l'installazione e spunta _Memorizza credenziali_, con lo stesso utente di Windows con cui gira il programma.

La console app deve:

- leggere solo i file `.pdf`, mai i `.tmp`; il numero prima del primo `_` è la stampante;
- dopo la stampa spostare il file in `stampati`, oppure in `errori`;
- se la cartella non si raggiunge, aspettare e riprovare, senza chiudersi;
- ripartire da sola quando il PC si riaccende.

## 2. Certificato HTTPS sui dispositivi

Su ogni dispositivo si installa **solo** `autorita-negozio.crt`, una volta. Non è segreto: si può copiare con una chiavetta o inviare per email. Non installare mai i file `.key`.

- **Windows**: doppio clic, _Installa certificato_, _Computer locale_, _Colloca tutti i certificati nel seguente archivio_, **Autorità di certificazione radice attendibili**. Chiudi e riapri il browser.
- **Android**: _Impostazioni_, cerca "certificato CA", _Installa comunque_, scegli il file. Serve un blocco schermo. Android poi avvisa che "la rete potrebbe essere monitorata": è normale, si riferisce a questo certificato. Usa Chrome.
- **iPhone**: apri il file, _Impostazioni_, _Profilo scaricato_, _Installa_. Poi _Generali_, _Info_, _Attendibilità certificati_ e attiva "Autorita del negozio". Su iPhone la fotocamera non legge i QR nell'app: resta il campo.

Poi apri `https://192.168.1.10`: non deve comparire nessun avviso. Aggiungi la pagina alla schermata Home.

**Scadenza.** L'autorità dura 10 anni, il certificato del server circa 2 anni e 2 mesi. La data la scrive `controlla.ps1`: mettila sul calendario un mese prima. Se scade, i browser bloccano l'app.

**Rinnovo**, o cambio di indirizzo: rimetti `autorita-negozio.key` in `C:\sneaker\certificati`, poi

```
powershell -ExecutionPolicy Bypass -File C:\sneaker\app\deploy\server\rinnova-certificato.ps1
```

Per un indirizzo nuovo aggiungi `-Indirizzo 192.168.1.20`. Alla fine togli di nuovo la chiave. Sui dispositivi non cambia niente.

## 3. Backup

**Cosa contiene**: database, foto, file `.env` con la chiave dell'app. È uno ZIP chiuso con password (AES-256): chi trova la chiavetta non legge i dati dei clienti. L'elenco dei nomi dei file si vede, il contenuto no.

**Quando**: 13:30 e 20:45, mentre si può continuare a vendere. Ogni file viene riletto subito, per essere sicuri che sia buono.

**Quanti**: tutti quelli degli ultimi 30 giorni, poi l'ultimo di ogni mese per 12 mesi. L'ultimo riuscito non si elimina mai. Trenta giorni bastano per accorgersi di un errore; tenere più a lungo i dati dei clienti senza motivo non serve.

**Preparare una chiavetta** (qui la lettera è E):

```
powershell -ExecutionPolicy Bypass -File C:\sneaker\app\deploy\server\prepara-chiavetta.ps1 -Lettera E
```

**Usane due.** Una collegata, l'altra a casa: scambiale ogni settimana. Una chiavetta sempre collegata non protegge da furto, incendio o virus. Se la seconda prende un'altra lettera, ripeti il comando con quella lettera.

**Se la dashboard dice che i backup hanno bisogno di te**:

| Messaggio             | Cosa fare                                                           |
| --------------------- | ------------------------------------------------------------------- |
| Disco non collegato   | Collega la chiavetta, poi avvia un backup a mano                    |
| Spazio libero         | Libera spazio sul disco indicato                                    |
| MySQL non risponde    | Vedi "Se qualcosa non va"                                           |
| Ultimo backup vecchio | Il PC è rimasto spento, o l'attività "Sneaker backup" è disattivata |

L'avviso compare dopo 36 ore senza backup: così dalla sera del sabato al lunedì mattina non dà falsi allarmi.

**Un backup a mano**: Utilità di pianificazione, "Sneaker backup", _Esegui_. Oppure `php.exe artisan app:backup`.

**Una volta al mese** fai la prova di ripristino qui sotto, fermandoti al punto 4.

## 4. Ripristino

Il ripristino **non tocca mai** i dati del negozio: crea sempre un database nuovo accanto.

### Prova, o recupero sullo stesso server

1. PowerShell come amministratore:

```
cd C:\sneaker\app
C:\sneaker\php\php.exe artisan app:restore
```

2. Scegli il backup dall'elenco. Per un file altrove: `artisan app:restore E:\sneaker-backup\sneaker_20270111_204500.zip`.
3. Scrivi la password di `root`. Leggi la tabella: le due colonne devono essere uguali e sotto deve esserci scritto che giacenze, pagamenti, numerazione e foto tornano. Se durante il backup si vendeva, il ripristino può avere qualche vendita in più: è normale.
4. **Se è una prova, premi Invio: hai finito.** Per un confronto cella per cella, a casse ferme: `artisan app:check-data sneaker_AAAAMMGG_HHMMSS`, con il nome del database appena creato.
5. **Se il negozio deve usare quei dati**: chiudi le casse e scrivi il nome del database, come mostrato. Prima viene fatto un backup di com'è adesso.
6. Riavvia il server e controlla l'ultima vendita, una giacenza e una foto.

Le vendite fatte dopo quel backup restano solo nel database di prima e vanno registrate di nuovo. **Attenzione alle fatture**: se dopo il backup ne erano uscite altre, i loro numeri verrebbero riusati. Prima di continuare parlane con il commercialista.

**Tornare indietro**: apri `C:\sneaker\app\.env` con il Blocco note come amministratore, rimetti il nome di prima in `DB_DATABASE=`, poi `artisan config:cache` e riavvia.

### Su un computer nuovo

1. Fai l'installazione completa. Va bene lo stesso indirizzo di prima.
2. Collega la chiavetta e avvia `artisan app:restore E:\sneaker-backup\nome-del-file.zip`.
3. Scrivi la password dei backup, quella **sulla carta**, non quella nuova creata dall'installazione.
4. Controlla la tabella e scrivi il nome del database per usarlo.
5. Riavvia. Il certificato è nuovo: reinstalla `autorita-negozio.crt` sui dispositivi. Per evitarlo, prima di `installa.ps1` rimetti in `C:\sneaker\certificati` la copia dell'intera cartella, se l'hai conservata.

Conserva a casa, con la chiavetta, anche l'ultimo pacchetto `sneaker-….zip`.

## 5. Aggiornamento

A negozio chiuso, con le casse chiuse. Il server resta fermo un paio di minuti.

1. Sul PC di sviluppo: test, commit, poi `deploy\crea-pacchetto.ps1`.
2. Porta il file sul server.
3. Sul server:

```
powershell -ExecutionPolicy Bypass -File C:\sneaker\app\deploy\server\aggiorna.ps1 E:\sneaker-abc1234.zip
```

Da solo: controlla il pacchetto, fa un backup, ferma tutto, cambia versione, aggiorna le tabelle, svuota e ricrea la cache (viste comprese), riavvia server e coda, controlla.

4. Prova subito un accesso, una ricerca e una ristampa.

**Se qualcosa va male**:

```
powershell -ExecutionPolicy Bypass -File C:\sneaker\app\deploy\server\torna-indietro.ps1
```

Rimette il programma di prima; dati e foto restano. Se l'aggiornamento aveva cambiato le tabelle e l'app dà errori, ripristina anche il backup fatto un attimo prima (capitolo 4). Per questo si aggiorna a negozio chiuso e si prova subito.

**Apache, PHP e MySQL**: controlla gli aggiornamenti ogni due o tre mesi, restando su PHP 8.4 e MySQL 8.4. Prima un backup. Per PHP e Apache: ferma il servizio `SneakerWeb`, metti da parte la cartella vecchia, estrai la nuova, rimetti `cacert.pem` e ripeti `installa.ps1`.

## 6. Prima dell'apertura

Finita la prova generale:

```
cd C:\sneaker\app
C:\sneaker\php\php.exe artisan app:open-shop
```

Chiede se tenere prodotti e fornitori e quali utenti sono persone vere. Poi elimina vendite, resi, fatture, movimenti, carichi, promozioni, stampe e aperture di cassa, e la numerazione riparte da 1. Prima fa un backup e chiede di scrivere `ELIMINA LE PROVE`.

**Funziona una volta sola**: dopo, il comando si rifiuta sempre. Fallo quando non farai più prove, e **prima** di caricare la merce vera.

Poi:

1. Butta etichette e ricevute di prova: i loro codici saranno usati di nuovo.
2. Svuota `C:\scontrini`, comprese `stampati` ed `errori`.
3. Carica la merce con carichi veri, così il costo medio è giusto.

## 7. Se qualcosa non va

Comincia sempre da qui: dice cosa funziona e cosa no, senza cambiare niente.

```
powershell -ExecutionPolicy Bypass -File C:\sneaker\app\deploy\server\controlla.ps1
```

| Cosa succede                            | Cosa fare                                                                                                                         |
| --------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------- |
| L'app non si apre da nessun dispositivo | Il server è acceso? Riavvialo e aspetta 2 minuti. Poi `controlla.ps1`                                                             |
| Non si apre da un solo dispositivo      | È sul Wi-Fi del negozio e non su quello dei clienti o sui dati mobili?                                                            |
| Avviso "connessione non privata"        | Certificato non installato su quel dispositivo, scaduto, o indirizzo cambiato                                                     |
| "Qualcosa non ha funzionato"            | Di solito MySQL è fermo: riavvia. Prima di rifare una vendita, guarda in Vendite se c'è                                           |
| MySQL non parte                         | Non cancellare niente. Controlla lo spazio sul disco. Il motivo è nel file `.err` in `C:\ProgramData\MySQL\MySQL Server 8.4\Data` |
| Le stampe non escono                    | Pagina Stampe: se sono in attesa, il problema è la console app o la stampante                                                     |
| Le email non partono                    | Pagina Fatture. Senza internet ripartono da sole, per 7 giorni                                                                    |
| Hai perso la password                   | `artisan app:admin tua@email.it --password`                                                                                       |
| Un venditore è bloccato dal PIN         | Aspetta (1, 5, poi 15 minuti) oppure scrivigli un PIN nuovo in Utenti                                                             |

I motivi tecnici sono in `C:\sneaker\app\storage\logs` e `C:\sneaker\log`. I log si eliminano o si riscrivono da soli.
