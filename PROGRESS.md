# Avanzamento

Specifiche: https://claude.ai/artifact/9fXsTV5FzrHeThonPA5Z31

**Prossimo passo: installare il server vero e fare la prova generale (`ISTRUZIONI-SERVER.md`, `PROVA-GENERALE.md`).** Il codice della tappa 16 è pronto; la tappa si chiude quando Alban ha ripristinato un backup e completato la giornata sui dispositivi veri.

## Tappe

- [x] 0. Base
- [x] 1. Accessi
- [x] 2. Catalogo
- [x] 3. Varianti e QR
- [x] 4. Prezzi
- [x] 5. Fornitori
- [x] 6. Carichi
- [x] 7. Sedi
- [x] 8. Stampa
- [x] 9. Carrello
- [x] 10. Vendita
- [x] 11. Fatture
- [x] 12. Resi e cambi
- [x] 13. Promozioni
- [x] 14. Rating
- [x] 15. Report
- [ ] 16. Installazione
- [ ] 17. Lingue (sessione 2 di 5 fatta)

## Come lavorare

- Progetto in `C:\Users\alban\Herd\sneaker`, aperto su http://sneaker.test. Serve PHP 8.4 o superiore.
- Una tappa per chat. Alla fine: test, controllo a 375, 768 e 1280 px, questo file, commit.
- Claude scrive i file; Alban esegue i comandi `php`, `npm` e `git push` sul PC.
- Un testo nuovo si scrive in italiano dentro `t()` nelle pagine o `__()` nel server, e si aggiunge a `lang/sq.json` (vedi Lingue).
- Controlli: `php artisan test`, `npm run check`, `npm run types:check`, `npm run build`.
- Dopo aver cambiato un modello in `resources/views`, soprattutto quello delle email: `php artisan view:clear`. Laravel prepara a parte la versione HTML e quella di solo testo dell'email, e la seconda può restare quella di prima.

## Decisioni

- Base: kit ufficiale Laravel 13 con React, TypeScript, Inertia, Tailwind 4 e accesso con Fortify.
- Italiano e albanese (tappa 17), fuso `Europe/Rome`. I messaggi di Laravel in italiano stanno in `lang/it`; le regole mancanti restano in inglese.
- Caratteri di sistema: nessun download da internet, in fase di build o di uso.
- Colori nel tema di `resources/css/app.css`; nessun altro CSS.
- Pulsanti, campi e menu a tendina sono alti 44 px sui dispositivi touch (`pointer-coarse:`).
- Importi in centesimi interi, mostrati con `formatCents` di `resources/js/lib/format.ts`.
- I test usano SQLite in memoria. Le prove con operazioni contemporanee vanno fatte su MySQL, perché SQLite non gestisce i lock di riga.

## Componenti comuni

`PageHeader`, `DataTable` (schede su telefono), `FormField`, `ConfirmDialog`, `EmptyState`.
Dalla tappa 8 anche `Warning`, un problema da risolvere in cima alla pagina.
Dalla tappa 17 anche `LanguageSwitch`, i pulsanti IT / SQ prima dell'accesso.
Dalla tappa 2 anche `RowLink` (prima colonna degli elenchi), `FormActions` (Salva, Annulla, Elimina), `Pagination` e `ProductPhoto`.
I primi cinque si vedono con dati di esempio su `/componenti`, solo in sviluppo. I componenti di base sono in `resources/js/components/ui`.

## Menu laterale (dopo la tappa 10)

- Le voci stanno in categorie, nell'elenco `menu` di `app-sidebar.tsx`: Dashboard da sola, poi Cassa, Magazzino, Catalogo, Stampa e Gestione. Una pagina nuova va in una di queste: Fatture in Cassa.
- È aperta una categoria sola: quella della pagina in cui si è, anche per le pagine interne come `/carichi/5`. Le voci non permesse e le categorie vuote non compaiono.
- Chi ha al massimo 7 voci, come il venditore, le vede tutte senza categorie (`MAX_FLAT_ITEMS` in `nav-main.tsx`).
- Con il menu ridotto alle icone le voci di una categoria si aprono di lato. Su telefono il menu si chiude dopo aver scelto una voce.

## Accessi (tappa 1)

- Tolti passkey, verifica email, doppio fattore, registrazione pubblica ed eliminazione dell'account.
- Il primo utente registrato è diventato amministratore con la migrazione. Per crearne un altro o recuperare l'accesso: `php artisan app:admin email@esempio.it`.
- Ruoli `admin` e `venditore` in `roles`, creati dalla migrazione. L'admin ha `*`, cioè tutti i permessi, anche quelli futuri.
- Permessi in `app/Enums/Permission.php` e, per l'interfaccia, in `resources/js/types/auth.ts`: vanno tenuti uguali. Nelle rotte si usa `can:`, nel codice `Gate::allows()`.
- Un permesso nuovo per il venditore si aggiunge al ruolo con una migrazione.
- Le pagine dell'amministratore vanno nel gruppo con `RequirePasswordAfterPin` di `routes/web.php`: chi entra con il PIN deve prima confermare la password.
- L'amministratore ha sempre email e password, il PIN è facoltativo. Il venditore ha sempre un PIN (6 cifre dalla tappa 16); email e password sono facoltative.
- PIN: 5 tentativi per persona, da qualunque dispositivo, poi un blocco che si allunga (tappa 16). La pagina `/pin` mostra i nomi degli utenti attivi con PIN a chi è nella rete del negozio.
- Un utente disattivato viene scollegato alla richiesta successiva. Nessuno può disattivare sé stesso o cambiarsi ruolo.
- `/` porta l'amministratore alla dashboard e il venditore alla cassa (tappa 9).

## Catalogo (tappa 2)

- Pagine `/prodotti`, `/categorie`, `/marche`, `/taglie`, con il permesso `catalog.manage`. Per ogni sezione una sola pagina `form.tsx`, per creare e modificare.
- Le migrazioni creano sette elenchi di taglie: Scarpe EU (36-50 dalla tappa 7, prima 16-50), Scarpe bambino EU (16-38, aggiunto dopo la tappa 4), Scarpe US e UK, XS-XXL, Numeriche, Taglia unica. Si modificano da `/taglie`, una taglia per riga; quelle che restano tengono il loro `id`. Marche e categorie partono vuote.
- La categoria decide le taglie. Può avere sottocategorie a più livelli, ognuna con le proprie taglie; `CategoryTree` dà percorsi e discendenti.
- Marche, categorie ed elenchi di taglie si eliminano solo se non usati. I prodotti si disattivano.
- Il prezzo si scrive in euro e `Money::toCents` lo converte in centesimi lavorando sul testo. L'IVA è un intero tra quelli di `Product::VAT_RATES` (22, 10, 5, 4).
- Foto: una per modello, JPEG, PNG o WebP. Il browser la riduce a 1200 px prima dell'invio, perché PHP di base accetta file fino a 2 MB.
- Le foto stanno in `storage/app/private/products` e passano da `/prodotti/{id}/foto`, visibile a chi ha fatto l'accesso, venditori compresi. Non serve `storage:link`.
- Test e schermate provati anche su MySQL 8.0.

## Varianti e QR (tappa 3)

- `/prodotti/{id}/varianti`: per ogni colore si toccano le taglie. Dopo aver creato un prodotto si arriva qui.
- Le varianti non si eliminano: una taglia tolta si disattiva e, se torna, riprende il suo codice. Rinominare un colore non cambia i codici.
- Il codice nasce dall'`id` della variante (`V` e otto cifre) e lo assegna il modello `Variant` alla creazione. `ScanCode` lo compone e lo legge: accetta anche `v1234` o `1234`, e riconosce i codici di vendita `S`.
- Il QR è un SVG creato da `QrCode` con `bacon/bacon-qr-code`, libreria già installata da Fortify: se si toglie Fortify va aggiunta a `composer.json`.
- `/articoli` è aperta a chi ha `stock.view`, venditori compresi: non mostra costi. Dalla tappa 7 cerca anche per nome e marca. `ScanField` è il campo per il lettore, che scrive come una tastiera e preme Invio.
- Con varianti già create, anche disattivate, sono bloccati: togliere una taglia usata, cambiare le taglie della categoria, spostare il prodotto in una categoria con taglie diverse.
- `avg_cost` esiste già in `variants`, ma nessuna pagina lo scrive.

## Prezzi (tappa 4)

- `/prodotti/{id}/prezzi`: prezzo base, prezzi delle varianti attive e storico, con il permesso `catalog.manage`. Il prezzo base si cambia anche dalla scheda prodotto.
- `PricingService` è l'unico punto che scrive `base_price_cents`, `price_cents` e `price_history`, e che dice il prezzo valido (`priceCents`). `base_price_cents` non è più tra i campi assegnabili di `Product`.
- Campo della variante vuoto: vale il prezzo base. Se una variante perde il suo prezzo, la riga nello storico si chiude e non se ne apre un'altra.
- Nello storico `valid_to` vuoto vuol dire in vigore. Salvare lo stesso prezzo non aggiunge righe.
- La migrazione crea una riga per ogni prodotto già presente, valida dall'ultima modifica del prodotto e senza utente: nell'elenco compare "Prezzo iniziale". Per questo `user_id` è facoltativo, a differenza delle specifiche.
- Una variante disattivata tiene il suo prezzo e lo ritrova se torna attiva.
- La regola `Price` controlla ogni prezzo di vendita scritto a mano; `PageLinks` prepara i dati per `Pagination`.
- Test e schermate provati anche su MySQL 8.0.

## Fornitori (tappa 5)

- `/fornitori`: anagrafica. Solo il nome è obbligatorio, ed è unico. I fornitori non si eliminano: si disattivano.
- `/prodotti/{id}/fornitori`: confronto dei costi e, sotto, i fornitori del prodotto con codice, ultimo costo, giorni di consegna e quantità minima. Togliere una riga scollega il fornitore dal prodotto.
- Tutto sta dietro `costs.view`, nelle rotte e nei pulsanti. Nessun'altra pagina riceve costi o fornitori: chi usa `Product::suppliers()` deve controllare quel permesso.
- I costi sono per pezzo e valgono per il modello, non per la singola variante. Si scrivono senza IVA o con IVA: l'altro campo si calcola nel browser (`resources/js/lib/vat.ts`) con l'aliquota del prodotto.
- Si salva solo il costo senza IVA, `last_cost_cents`: confronto, carichi e costo medio usano quello. Riaprendo la pagina, il costo con IVA può differire di un centesimo da quello scritto, per l'arrotondamento.
- Il confronto va dal costo più basso al più alto. Chi è disattivato o senza costo resta visibile, ma non conta per "Più basso" e per la differenza.
- Un fornitore disattivato resta sui prodotti già collegati, ma non si può aggiungere ad altri.
- La regola `Price` accetta il nome da usare nei messaggi: `new Price('costo')`.
- `ProductLinks` contiene i pulsanti tra le pagine dello stesso prodotto: una pagina nuova si aggiunge lì.
- Test e schermate provati anche su MySQL 8.0.

## Carichi (tappa 6)

- `/carichi`: elenco, con le bozze in cima. Un carico si scrive in bozza, si rilegge nel riepilogo `/carichi/{id}` e da lì si conferma, si modifica o si elimina. Da confermato si può solo leggere.
- Serve sia `goods.receive` sia `costs.view`, perché ogni carico mostra i costi: per delegare i carichi a un ruolo vanno dati tutti e due.
- La migrazione crea le sedi Negozio, Magazzino e Difettosi. La merce di un fornitore può arrivare solo nelle prime due.
- `StockService` è l'unico punto che scrive `stock_movements` e `stock_levels`. Dentro una transazione si chiama prima `lock()` con tutte le varianti, poi `move()` per ogni movimento. `lock()` blocca le varianti in ordine di `id`.
- `CostService` è l'unico punto che scrive `avg_cost`: in euro con quattro decimali, senza IVA, calcolato con numeri interi. La giacenza usata è quella di tutte le sedi insieme, difettosi compresi. Il calcolo segue l'ordine delle conferme, non la data di arrivo.
- `GoodsReceiptService` salva, elimina e conferma. La conferma blocca la riga del carico: due conferme insieme, provate su MySQL, caricano la merce una volta sola.
- Alla conferma l'ultimo costo del fornitore si aggiorna da solo e, se manca, nasce il collegamento con il prodotto. Se nel carico un prodotto ha più costi vale l'ultima riga.
- Nel modulo ogni modello ha un costo e i pezzi per colore e taglia. Se è arrivato a due costi, si aggiunge due volte.
- `/prodotti/{id}/costi`: pezzi e costo medio di ogni variante e storico dei costi, cioè le righe dei carichi confermati. Una variante mai caricata non ha costo medio.
- Un documento nuovo che muove merce va aggiunto a `Relation::enforceMorphMap` in `AppServiceProvider`, e la sua causale a `MovementReason`.
- Un errore in un carico confermato si corregge con una rettifica. Il costo medio, però, per ora non si può correggere a mano.
- Test e schermate provati anche su MySQL 8.0.

## Sedi (tappa 7)

- `/articoli?cerca=`: un codice apre la sua taglia, un testo l'elenco dei modelli con prezzo e pezzi, per esempio "0 in negozio, 3 in magazzino". I difettosi compaiono solo se ci sono. Un numero come "574" vale prima come nome, poi come codice.
- `StockOverview` prepara prezzo e giacenze per tutte le pagine della tappa. Lo vedono i venditori: non aggiungere costi o fornitori.
- `/trasferimenti`: per tutti (`stock.transfer`), anche da e verso Difettosi. Non c'è bozza: si salva già con i due movimenti. Per correggere si registra quello contrario.
- Se escono più pezzi di quelli che risultano, l'app avvisa e chiede conferma, poi lascia passare: la sede va sotto zero. Vale per trasferimenti e rettifiche.
- `/rettifiche`: solo amministratore (`stock.adjust`). In `stock_movements` il documento è ora facoltativo: una rettifica a mano non ne ha uno e il motivo sta in `note`. `StockService::move` rifiuta un movimento senza documento e senza motivo.
- `/inventari`: solo amministratore, un solo inventario aperto per sede. Si salva la conta poco alla volta.
- Merce che si muove durante l'inventario: ogni conta salva anche i pezzi che risultano in quel momento (`expected_qty`) e la conferma applica solo la differenza. Chi riconta una taglia riparte dalla giacenza di quel momento. Una rettifica a mano per un pezzo già contato come mancante lo toglierebbe due volte.
- Ciò che non è stato contato resta com'è; con "Segna 0" si azzera. Campo vuoto vuol dire non contato, zero vuol dire che non ce ne sono.
- La conferma crea una rettifica per ogni differenza, con l'inventario come documento. Da confermato non si modifica e non si conferma di nuovo.
- Trasferimenti, rettifiche e inventari non cambiano il costo medio.
- `ProductPicker` mostra subito gli articoli disponibili, venti alla volta, anche nel modulo del carico. Con il lettore, in trasferimenti, rettifiche e inventario ogni lettura aggiunge un pezzo.
- Scarpe EU parte da 36: la migrazione toglie le taglie più piccole, tranne quelle già usate da una variante.
- Nei test, `ChecksStock` ha `assertStockMatchesMovements`: va chiamato in ogni test che muove merce.
- Provato su MySQL 8.0 con processi separati: due trasferimenti insieme sugli stessi pezzi, trasferimenti opposti, due conferme dello stesso inventario, conferma durante i trasferimenti. Le giacenze coincidono sempre con i movimenti.

## Stampa (tappa 8)

- `PrintService` è l'unico punto che crea i PDF, li scrive nella cartella e ne segue lo stato. Si chiama dopo aver salvato il documento, mai dentro la sua transazione: se la stampa non riesce, l'errore resta scritto in `print_jobs` e non annulla niente.
- Il file nasce `.tmp` e diventa `.pdf` da completo. Nome: `{id stampante}_{AAAAMMGGhhmmss}_{6 caratteri}.pdf`. L'app crea da sola `stampati` e `errori`, ma non la cartella principale: se manca, lo dice.
- Libreria PDF: `dompdf/dompdf`. TCPDF è superata per dichiarazione del suo autore, mPDF è pesante e GPL. Le etichette si disegnano a misura con `LabelPdf`; ricevute e fatture si potranno scrivere in Blade con poco CSS.
- Etichetta pensata per 50 × 30 mm e adattata agli altri formati, minimo 30 × 20 mm. Sotto il QR c'è il codice scritto. I nomi lunghi si rimpiccioliscono e poi si tagliano con "…"; taglia e prezzo non si tagliano mai. Un modulo del QR occupa un numero intero di punti a 203 dpi.
- `/etichette?carico={id}`: solo per un carico confermato, propone un'etichetta per pezzo. Senza `carico` si scelgono gli articoli con `ProductPicker`. Il PDF nasce quando si preme Stampa. Al massimo 3000 etichette per volta.
- `/stampe`: lo stato si legge dalla cartella all'apertura e poi ogni 5 secondi, finché c'è una stampa in attesa. Una stampa riuscita è definitiva. Un file che non è in nessuna cartella lascia lo stato di prima, quindi dopo 2 minuti compare l'avviso. La dashboard segnala i problemi degli ultimi 7 giorni.
- Ripetere rifà il PDF con i prezzi di adesso. Una stampa in attesa o in errore riparte sulla stessa riga, e il vecchio file in attesa si elimina; una già stampata crea una riga nuova. Quattro ripetizioni insieme, provate su MySQL, creano un solo file.
- Una stampa in attesa o in errore si può anche annullare (dopo la tappa 13): il file si toglie dalla cartella e la riga resta come "Annullata", senza avvisi. Il documento resta valido; ristampandolo nasce una riga nuova. Se il servizio l'aveva già presa e la stampa, lo stato diventa "Stampata". Senza cartella non si annulla, altrimenti il file uscirebbe quando torna.
- In `print_jobs` ci sono in più, rispetto alle specifiche, `labels` (le etichette richieste, per rifare il PDF), `error` e `sent_at`. Per le etichette `document_id` è il carico.
- `/stampanti`: la migrazione crea Etichette 50 × 30, Ricevute 80 e Fatture 210 × 297 mm, valori provvisori. Il tipo non cambia dopo la creazione. Non si eliminano: si disattivano.
- `/impostazioni` e tabella `settings`: la cartella di stampa è di partenza `C:\scontrini`. Si legge con `ShopSettings`, che contiene i valori di partenza. Il salvataggio prova a scrivere un file.
- `php artisan app:clean-prints` elimina i file in `stampati` più vecchi di 30 giorni. Lo avvia ogni giorno l'Utilità di pianificazione di Windows. I file in `errori` non si eliminano.
- Etichette e stampe richiedono `labels.print`, stampanti e impostazioni `settings.manage`: oggi li ha solo l'amministratore.
- Nei test, `UsesPrintFolder` crea una cartella vera e legge pagine e testi dei PDF.
- Un documento nuovo da stampare va aggiunto a `PrintedDocument` e a `PrintService::pdf()`.
- Provato su MySQL 8.0 e nel browser. QR letti da ZBar e ZXing sul PDF a 203 dpi; manca la prova su carta.

## Carrello (tappa 9)

- `/cassa`: per chi ha `sales.create`; `/inizio` ora porta qui. La prima volta chiede quale cassa è il dispositivo e la ricorda in un cookie.
- `/casse`: solo amministratore (`settings.manage`). La migrazione crea Cassa 1 e Cassa 2 con le prime stampanti di ricevute e fatture. Disattivando una cassa, il suo carrello va tra i sospesi.
- `CartService` è l'unico punto che scrive `carts` e `cart_lines`. Ogni operazione blocca prima la riga della cassa: il carrello attivo resta uno solo anche con due dispositivi sulla stessa cassa, che vedono lo stesso carrello.
- Un carrello ha sempre almeno una riga: svuotandolo si elimina. Non contiene prezzi, non muove e non prenota la merce.
- Riprendendo un sospeso, il carrello aperto va in sospeso da solo. I sospesi restano finché qualcuno li riprende, anche nei giorni dopo.
- `user_id` del carrello è chi l'ha iniziato e poi chi l'ha sospeso.
- `suspended_at`, in più rispetto alle specifiche, resta anche dopo la ripresa: il prezzo di allora si legge dallo storico con `PricingService::pricesAt` e, se è diverso, la riga lo segnala.
- `CartOverview` prepara carrello, sospesi e totali per la pagina. Lo vedono i venditori: non aggiungere costi o fornitori.
- Le operazioni rispondono in JSON con il carrello aggiornato. `useTill` le manda una alla volta, in ordine: le letture veloci non si perdono. Se la rete manca, un avviso resta finché non si preme "Ho capito" e si ricarica il carrello vero.
- `useScanner` raccoglie le letture anche con una finestra aperta o con il cursore nella quantità. Su tablet e telefono il campo è attivo senza tastiera, che si apre toccandolo.
- Un codice con la lettera aggiunge un pezzo; un numero o un testo apre l'elenco. Un codice breve come "V8" vale prima come nome, se quel nome c'è.
- `ScanField` accetta `onSearch`; `ProductPicker` accetta `search`, `details` e `aside`, per usare un campo solo. Colori nuovi nel tema: `success` e `warning`.
- Su tablet, in cassa il menu si riduce alle icone e uscendo torna com'era.
- Provato su MySQL 8.0 con processi separati: letture insieme sulla stessa cassa, quindici riprese doppie dello stesso carrello, sospensioni e letture insieme. Mancano le prove con un lettore vero e su un tablet e un telefono veri.

## Vendita (tappa 10)

- `SaleService` è l'unico punto che scrive `sales`, `sale_lines` e `payments`; `RegisterSessionService` apre e chiude le casse. Tutti e due bloccano prima la riga della cassa: una vendita sta tutta prima o tutta dopo la chiusura.
- Ordine dei blocchi: cassa, apertura, varianti in ordine di `id`, prodotti. Prezzi, IVA e costo medio si leggono dopo, con un blocco: altrimenti MySQL darebbe quelli di prima della fila.
- La pagina manda totale e carrello che ha mostrato. Se non sono quelli di adesso il server non incassa e risponde con `changed`: la finestra mostra cosa è cambiato e chiede conferma.
- `client_uuid` è uno per carrello e nasce nel browser con `createUuid`, perché `crypto.randomUUID` esiste solo in HTTPS. La stessa richiesta ripetuta dà la stessa vendita e non stampa di nuovo.
- In `sales` c'è in più `cash_received_cents`, i contanti dati dal cliente: serve per il resto in ristampa. Nei pagamenti c'è solo l'incassato.
- In `sale_lines` c'è in più `inactive`: un articolo disattivato già nel carrello si vende, e la riga lo registra. `return_id` e `promotion_id` arrivano con le loro tappe.
- Vendite, righe, pagamenti e chiusure non si modificano: i modelli rifiutano.
- Il venditore vede i contanti attesi prima di contare (scelta di Alban). Se durante la conta arriva una vendita, la chiusura si ferma e mostra i nuovi attesi.
- Il carrello resta anche dopo la chiusura. Una cassa aperta da un giorno prima si segnala ma vende. Una cassa aperta non si può disattivare.
- `/vendite`: ognuno le proprie, l'amministratore (`reports.all`) quelle di tutti. Se è entrato con il PIN vede le sue finché non conferma la password (`RequirePasswordAfterPin::isUnlocked`). `/chiusure`: solo amministratore.
- `SaleOverview` prepara le vendite per le pagine. Lo vedono i venditori: non aggiungere costi o margini. `unit_cost` è nascosto nel modello.
- La ricevuta è `ReceiptPdf`, disegnata come le etichette: `DrawnPdf` contiene le parti comuni. L'altezza segue gli articoli. Prezzi e importi sono quelli della vendita, i nomi quelli di adesso nel catalogo.
- `PrintService::printReceipt` stampa e ristampa. Una ricevuta non uscita riparte sulla stessa riga, così non ne escono due; se è già stampata ne nasce un'altra. Da `/vendite` si stampa sulla cassa del dispositivo o, se non è scelta, su quella della vendita.
- Nell'accesso con PIN si sceglie anche la cassa, facoltativa: usa lo stesso cookie `cassa`.
- `TillDialog` è la finestra della cassa, a tutto schermo su telefono; `MoneyField` è il campo per un importo. Con l'incasso aperto una lettura non entra nel carrello, e la finestra lo dice.
- Nei test, `UsesTill` apre la cassa, riempie il carrello e incassa.
- Provato su MySQL 8.0 con processi separati: ultimo pezzo su due casse, stessa richiesta quattro volte insieme, due dispositivi sullo stesso carrello, chiusura durante una vendita, quattro aperture e quattro ristampe insieme, 120 vendite su due casse con cambi di prezzo e trasferimenti. Giacenze, pagamenti, totali e attesi coincidono sempre.
- Mancano la prova su carta della ricevuta e quella con un lettore, un tablet e un telefono veri.

## Fatture (tappa 11)

- `InvoiceService` è l'unico punto che scrive `invoices` e `document_sequences`. `SaleService::sell` riceve il cliente e chiama `issue` per ultima cosa, nella stessa transazione: se la fattura non riesce non resta neppure la vendita.
- Ordine dei blocchi: quelli di `SaleService`, poi la riga di `document_sequences`. Numero e riga nascono con un solo `INSERT ... ON DUPLICATE KEY UPDATE`: leggere e poi scrivere farebbe bloccare a vicenda le prime due fatture dell'anno.
- Numero `5/2027`, da 1 ogni anno. L'ora si legge dopo la fila, così date e numeri hanno lo stesso ordine; chi aspetta oltre la mezzanotte di Capodanno resta nell'anno in cui ha chiesto.
- Fattura dopo la ricevuta (scelta di Alban): da `/vendite`, solo nello stesso giorno della vendita. Con la fattura la ricevuta si stampa solo se si spunta la casella.
- IVA in `VatSummary`: si sommano gli importi di ogni aliquota, si ricava l'IVA (totale × aliquota ÷ (100 + aliquota)) e si arrotonda una volta sola al centesimo; l'imponibile è la differenza. La somma è sempre il totale pagato.
- In `invoices` ci sono in più, rispetto alle specifiche, `company_data`, `lines_data` e `customer_name` (per la ricerca). PDF ed email leggono solo la fattura, mai catalogo e impostazioni. Il modello rifiuta modifiche ed eliminazioni.
- Cliente: `InvoiceFields` ha le regole, `TaxCode` le cifre di controllo. Solo clienti italiani; codice destinatario e PEC facoltativi, se mancano si salva `0000000`; niente Pubblica Amministrazione. Un'azienda può avere solo il codice fiscale, come le associazioni.
- Regime fiscale "da definire": facoltativo, non blocca le fatture. L'IVA è calcolata come in regime ordinario.
- `InvoicePdf` usa `resources/views/pdf/invoice.blade.php`, sempre in A4. `PrintService::invoicePdf` dà lo stesso PDF a stampa ed email.
- `ShopMailService` è la casella del negozio: rilegge le impostazioni a ogni invio, spiega gli errori e serve anche al recupero password. Senza casella vale il file `.env`, che in sviluppo scrive nei log.
- La password della casella è cifrata con `APP_KEY` e alla pagina arriva solo `has_password`. Cambiando server, protezione o utente va riscritta.
- `InvoiceMailService` crea insieme la riga di `email_logs` e il lavoro in coda. `SendInvoiceEmail` riprova ogni minuto per 7 giorni se il server non si raggiunge; se il server rifiuta, l'invio va in errore. Due invii allo stesso indirizzo non aspettano insieme.
- `/fatture`: solo amministratore. Avvisa se un'email aspetta da più di 10 minuti: di solito manca internet o la coda è spenta.
- `SaleAccess` dice chi vede una vendita e su quale cassa ristampa: vale anche per le fatture.
- Nei test, `IssuesInvoices` prepara azienda, casella e clienti.
- Provato su MySQL 8.0 con processi separati: prime due fatture dell'anno insieme, 240 vendite su sei casse con un guasto ogni quattro, stessa richiesta e stessa vendita da sei processi, Capodanno con l'orologio che avanza, invii e ristampe insieme. Nessun numero saltato o doppio.
- Provato nel browser con un server SMTP finto. Mancano la prova con una casella vera e quella su carta.

### Coda

- Senza coda accesa le email restano in attesa. Vendite, fatture e stampe funzionano lo stesso.
- In sviluppo: `php artisan queue:work` in un terminale aperto. Dopo aver cambiato il codice va riavviata: `php artisan queue:restart`, poi di nuovo il comando.
- Sul server la crea `installa.ps1` (tappa 16): un'attività pianificata di Windows ogni minuto. Se la coda è già accesa Windows non ne avvia un'altra; se si ferma, riparte entro un minuto, anche dopo un riavvio.

## Resi e cambi (tappa 12)

- `ReturnService` è l'unico punto che scrive `returns`, `return_lines` e i rimborsi in `payments`. Il modello si chiama `SaleReturn`, perché `Return` è una parola riservata di PHP. Resi e righe non si modificano e non si eliminano.
- Ordine dei blocchi: cassa, apertura, vendita di partenza, varianti in ordine di `id`, prodotti, numerazione. La vendita bloccata mette in fila due resi, e un reso con la fattura della stessa vendita. Le letture senza blocco vengono dopo quei tre blocchi: così vedono i dati di adesso.
- `client_uuid` di `returns` nasce nella pagina: la stessa richiesta dà lo stesso reso e non stampa e non invia di nuovo.
- Termine: `return_days` in `settings`, 15 giorni, da 1 a 30. Il giorno della vendita non conta e l'ultimo è compreso. Vale subito anche per le vendite già fatte. Difetti: 2 anni, poi il reso è rifiutato. I conti stanno in `ReturnTerms`.
- Il termine guarda solo il motivo: un difetto con condizione "vendibile" è accettato anche dopo i 15 giorni.
- La nuova vendita di un cambio ha la sua data, quindi il termine riparte da lì.
- `SaleBalance` dice i pezzi ancora da rendere e quanto si può rimborsare con ogni metodo.
- Rimborso misto: l'app propone prima la carta, fino a quanto era stato pagato con carta, e il resto in contanti. Si può cambiare entro quei limiti.
- Cambio: la parte del reso che paga la nuova vendita sono due righe opposte in `payments`, con lo stesso metodo e `exchanged` vero: una negativa sul reso, una positiva sulla vendita. Il denaro vero, con `exchanged` falso, è solo la differenza. Così ogni documento somma al suo totale, gli attesi cambiano solo della differenza e la nuova vendita ricorda con quale metodo rimborsare. `paidCents` conta solo il denaro vero.
- `SaleService::price` e `record` servono sia alla cassa sia al cambio. Il cambio non usa il carrello della cassa. Un articolo disattivato non si può dare in cambio.
- Costo medio: il pezzo rientra al costo salvato nella riga di vendita, come un carico a quel costo (`CostService::takeBack`), anche se va in Difettosi. Costo del venduto meno resi più valore del magazzino resta uguale a quanto si è speso. Se quel costo è zero, cioè non si conosceva, il medio non cambia.
- Per il report (tappa 15): `returns.seller_id` è chi aveva fatto la vendita, `user_id` chi registra il reso. `return_lines` copia prezzo, IVA e costo della vendita: il margine da togliere è quello di allora. La nuova vendita di un cambio è di chi la registra.
- Nota di credito: `InvoiceType::CreditNote`, serie sua, `InvoiceService::credit`. Azienda, cliente e nomi degli articoli sono quelli della fattura. `VatSummary::credit` calcola l'IVA di tutto il reso fin qui meno quella già accreditata: una singola nota può differire di un centesimo dal calcolo fatto da sola, ma la somma non supera mai la fattura e alla fine coincide.
- Una vendita con un reso non si fattura più. La nuova vendita di un cambio sì, nello stesso giorno: la pagina del reso lo ricorda se quella di prima aveva la fattura.
- In `totals_data.payments` il metodo `cambio` è la parte coperta dal reso: né contanti né carta. Per l'XML andrà deciso come indicarla.
- `/resi`: ognuno quelli che ha registrato, l'amministratore tutti. Chi ha fatto la vendita vede che c'è un reso, ma non lo apre. Per la vendita di un altro, la pagina del reso non dà né venditore né cliente.
- La ricevuta di reso (`ReturnReceiptPdf`) non ha QR; con un cambio si stampa anche la ricevuta della nuova vendita. `RollPdf` contiene le parti comuni delle ricevute.
- `/chiusure`: `SessionTotals` divide vendite e rimborsi. Fondo più vendite meno rimborsi in contanti dà gli attesi; i cambi coperti dal reso stanno a parte.
- `PaymentFields` è il pagamento, comune a incasso e cambio; `SizeButtons` sono le taglie da toccare; `requestJson` manda una richiesta senza cambiare pagina.
- Nei test, `MakesReturns` prepara e manda resi e cambi; `assertPaymentsMatch` controlla i pagamenti.
- Provato su MySQL 8.0 con processi separati: stesso pezzo da tre casse, stessa conferma cinque volte insieme, reso e fattura insieme in tutti e due gli ordini, resi durante la chiusura, 150 note da sei casse con un guasto ogni quattro, errori a metà di un cambio, circa 1500 operazioni miste su sei casse. Nessun numero saltato, nessun blocco incrociato; giacenze, pagamenti, attesi, note e valore del magazzino coincidono sempre.
- Mancano la prova su carta e quella con un lettore, un tablet e un telefono veri.

## Promozioni (tappa 13)

- `/promozioni`, in Catalogo: in corso, future, non attive e finite. Solo `catalog.manage`. `PromotionService` è l'unico punto che scrive `promotions` e `promotion_items`.
- Come parte e finisce da sola: salvandola, `PricingService::syncPromotions` scrive subito in `price_history` le righe `promozione` con inizio e fine già decisi. Il prezzo di adesso è la riga che contiene l'ora di adesso: niente attività pianificate.
- `syncPromotions` riscrive solo da adesso in poi. Va chiamato ogni volta che cambia ciò da cui dipendono gli sconti: promozioni, listino, categoria di un prodotto, posto di una categoria. Chi aggiunge un modo nuovo di cambiarli deve chiamarlo.
- `valid_from` è compreso, `valid_to` escluso: all'ora di fine vale già il prezzo pieno. Una riga senza variante vale per le varianti senza un prezzo loro.
- In ogni momento c'è una sola promozione per articolo, la più conveniente; a pari prezzo la più vecchia (`PromotionTimeline`). Se quella lunga è interrotta da una più forte, nello storico ha due righe.
- Percentuale: `(listino × (100 − sconto) + 50) ÷ 100` con numeri interi, sul prezzo di un pezzo. È il centesimo più vicino e il mezzo centesimo va in su; mai sotto 1 centesimo. Poi si moltiplica per i pezzi.
- Prima dell'inizio, o se non è attiva, si cambia tutto e si può eliminare. Da cominciata si può solo spostare la fine o fermarla: nome, sconto e articoli compaiono in vendite, ricevute e storico. Da finita non si tocca. Per il resto c'è "Copia in una nuova".
- Se l'ora di inizio è già passata comincia al salvataggio, mai nel passato. I prodotti messi in una categoria in promozione vi entrano subito.
- Ora legale: l'ora che non esiste e quella che si ripete si rifiutano (`ShopTime`). `ShopMoment` legge un'ora ripetuta come la prima delle due: PHP leggerebbe la seconda, e una promozione fermata alle 2:50 durerebbe un'altra ora.
- Minimo a 30 giorni (`lowest`, `lowestBefore`): il prezzo più basso davvero praticato, altre promozioni comprese, nei 30 giorni prima che la promozione cominci a valere per quel modello. Il listino cambiato dopo non conta. In vendita da meno di 30 giorni: si guarda da quando c'è e si scrive la data. Mai in vendita prima: nessun minimo.
- Una variante con un prezzo suo ha il suo minimo; per i giorni in cui non lo aveva conta quello del modello. Due promozioni vicine o sovrapposte: la seconda conta anche il prezzo scontato della prima. L'eccezione di legge per i ribassi progressivi non è usata: da chiedere al commercialista.
- `quote` e `quotes` danno prezzo pieno, prezzo da pagare e promozione; `quotesForSale` è per vendere, dopo i blocchi. L'ora si legge una volta sola e diventa `sold_at`: ogni vendita ha il prezzo di quel secondo.
- `pricesAt`: in un secondo con un cambio fatto a mano dà il prezzo di prima; un inizio o una fine programmati valgono dal loro secondo esatto.
- Ordine dei blocchi: `price_lock` (una riga vuota in `settings`, che mette in fila le modifiche ai prezzi), varianti in ordine di `id`, prodotti, storico, promozioni. Chi cambia un prezzo usa `PricingService::change`, che può ripartire da capo, e `lock` prima di scrivere sui prodotti.
- Le vendite leggono lo storico con un blocco, un prodotto per volta e dall'indice: altrimenti MySQL blocca anche i prodotti vicini.
- Anteprima (`PromotionPreview`): obbligatoria prima di salvare, da rifare se si cambia qualcosa. Il confronto con il costo medio è senza IVA e arriva solo a chi ha `costs.view`; il costo non si manda mai.
- Ricevuta: prezzo pieno, sconto con il nome, prezzo pagato e risparmio. Fattura: il prezzo della riga è quello pagato, da cui nasce l'IVA; prezzo pieno e sconto sono una nota sotto l'articolo, salvata in `lines_data` solo se c'è lo sconto e utile per l'XML.
- Etichette: si sceglie prezzo pieno (proposto) o in promozione; la scelta sta in `print_jobs.promotion_prices`. Ripetendo la stampa valgono i prezzi di adesso.
- In `promotions` ci sono in più, rispetto alle specifiche, `stopped_at` e `user_id`; in `price_history` `promotion_id`.
- `Price` e `LowestPrice` sono i componenti per i prezzi. Una categoria usata da una promozione non si elimina.
- Nei test, `MakesPromotions` crea promozioni e `assertSalesMatchHistory` confronta le vendite con lo storico.
- Provato su MySQL 8.0 con processi separati: sei casse che vendono e cambiano mentre tre amministratori creano, fermano e spostano promozioni e cambiano il listino, anche a Capodanno e al cambio dell'ora; quattro promozioni salvate insieme sugli stessi articoli. Prezzi, storico, pagamenti, attesi e giacenze coincidono sempre.
- Mancano la prova su carta delle etichette in promozione e quella con un lettore, un tablet e un telefono veri.

## Rating (tappa 14)

- `/rating`, in Catalogo: prodotti con media e resi per difetto, ricerca, categoria, ordine, "Non votati" e scelta di quelli da confrontare. `/prodotti/{id}/rating`: i voti. `/categorie/{id}/criteri`: i criteri, dal pulsante nella categoria. Tutto con `ratings.manage`.
- `RatingService` è l'unico punto che scrive `rating_criteria` e `product_ratings`. Ordine dei blocchi: categoria o prodotto, criteri, voti.
- Criteri con più livelli (`CriteriaTree`): si parte dalla categoria del prodotto e si sale; valgono quelli della prima che ne ha almeno uno attivo, e solo quelli. Due elenchi non si sommano. Disattivandoli tutti, una sottocategoria torna a usare quelli di sopra.
- Gli elenchi per scarpe e vestiti sono solo proposti, in `CriteriaController::PROPOSALS`: non si creano da soli e non creano categorie.
- Un criterio con dei voti non si elimina: si disattiva. Una categoria con criteri votati non si elimina, anche se è vuota; i criteri mai usati vanno via con lei.
- Un voto resta legato al suo criterio. Se il prodotto cambia categoria, o la categoria si sposta, i voti restano salvati ma contano solo quelli sui criteri che valgono adesso. Gli altri si vedono in "Voti che ora non contano" e tornano da soli nella media se quei criteri tornano a valere. Due criteri con lo stesso nome in categorie diverse sono due criteri.
- Togliere un voto elimina la riga, con la nota: chi e quando restano solo per i voti che ci sono.
- La pagina manda solo i voti toccati e ciò che mostrava prima (`seen`): due persone su criteri diversi non si cancellano il lavoro; sullo stesso criterio la seconda viene avvisata, non si salva niente e salvando di nuovo vale il suo.
- `RatingStats` è l'unico punto che calcola, da riusare nella tappa 15: `scores` e `defects` per un elenco di prodotti, `scoreQuery` e `defectQuery` da unire a una query. Due query per elenco, quanti che siano i prodotti: un test lo controlla.
- Media (`RatingScore`): somma ÷ voti, arrotondata una volta sola al decimo più vicino, con il mezzo decimo in su (4,25 → 4,3). Interi in decimi: 43. L'ordine dell'elenco usa la media non arrotondata; a pari media viene prima chi ha più criteri votati.
- Resi per difetto (`DefectRate`): da sempre, su tutte le vendite, perché la garanzia dura due anni e un difetto torna anche molto dopo. Conta il motivo, non la condizione. La nuova vendita di un cambio è una vendita. Un decimale, tolto se è zero.
- "Pochi dati" sotto 20 pezzi venduti (`RELIABLE_FROM`): lì un reso in più sposta la percentuale di oltre 5 punti. Ordinando per difetti vengono prima i dati affidabili, poi i pochi dati, poi chi non ha vendite.
- Confronto (`RatingComparison`): `/rating/confronto?prodotti=12,34`, da 2 a 4 prodotti, solo se i criteri vengono dalla stessa categoria. "Più alto" compare anche a pari merito, ma non se i voti della riga sono tutti uguali o ce n'è uno solo.
- Prezzo del confronto: da `PricingService`, sulle varianti attive; se sono diversi, "da … a …".
- Costo e margine (`ProductMargin`): solo con `costs.view`, altrimenti non arrivano alla pagina. Senza IVA, sul prezzo di adesso. Le varianti pesano per i pezzi rimasti, tutte uguali se non ne resta nessuno. Mai caricato: "Costo non conosciuto".
- Fino a 1023 px il confronto è un riquadro per criterio con il nome accanto a ogni voto; da 1024 px una tabella con i nomi fermi in alto.
- `Average`, `Defects` e `ScoreField` sono i componenti di media, resi e voto. Nei test, `MakesRatings` scrive criteri e voti.
- Provato su MySQL 8.4 con sei processi separati: stesso voto da sei persone insieme, voti misti mentre due cambiano i criteri. Nessun voto doppio, coperto senza avviso o perso, nessun blocco incrociato.
- Manca la prova su un tablet e un telefono veri.

## Report (tappa 15)

- `/report`, in Cassa: è fatto con gli stessi numeri di Vendite, Resi e Chiusure, e lì lo trova anche il venditore. Le altre pagine sono schede: `/report/venditori`, `/report/margini`, `/report/resi`, `/report/anomalie`. Periodo e filtri stanno nell'indirizzo.
- I calcoli stanno in `app/Support/Reports`. `SalesReport` è l'unico punto che somma vendite, resi e pagamenti: per giorno, venditore o cassa cambia solo il raggruppamento. Dà sempre `Figures`, che si sommano; il totale di una pagina è la somma delle sue righe.
- Parole: venduto e reso sono il valore dei pezzi; incassato e rimborsato il denaro. In un cambio la parte coperta dal reso è venduta e resa, ma non incassata. Venduto − reso = incassato − rimborsato = incasso netto.
- Conta il giorno, non la chiusura. Una cassa aperta conta subito; una a cavallo della mezzanotte si divide tra i due giorni. `ClosingCheck` mostra a parte la quota fuori dal periodo: report + fuori dal periodo = `SessionTotals`.
- `ClosingCheck` controlla anche, cassa per cassa, che i documenti valgano quanto i loro pagamenti e che gli attesi scritti alla chiusura siano ancora quelli. Se qualcosa non torna nomina la cassa e i due importi.
- Un cambio conta tutto nel momento della nuova vendita, scritta un attimo dopo il reso: altrimenti a mezzanotte le due metà finirebbero in due giorni.
- `SalesReport::snapshot`: tutte le letture di una pagina in una transazione, che su MySQL vede un momento solo e non blocca le casse. Senza, vendendo intanto, i totali non coincidono quasi mai. Una pagina nuova di report deve usarla.
- Confronto (`ReportPeriod`): oggi e ieri con lo stesso giorno della settimana scorsa; settimana, mese e anno con quelli prima; le date a scelta con altrettanti giorni subito prima. Se il periodo non è finito, anche l'altro si ferma allo stesso giorno e ora.
- Margini (`MarginReport`): ogni pezzo si arrotonda al centesimo una volta sola, ricavo senza IVA e costo, e poi si moltiplica. Così le righe sommano al totale comunque si dividano, e un reso toglie esattamente ciò che la vendita aveva aggiunto. Rispetto all'imponibile delle fatture, arrotondato sul totale, può differire di pochi centesimi.
- Categorie: ognuna comprende le sottocategorie; aprendola si dividono le stesse vendite, con una riga per ciò che non sta in una sottocategoria. Categoria e marca sono quelle di adesso, perché la vendita non le salva.
- Costo zero: pezzi e incasso a parte, mai nel margine. "Costo non conosciuto" se ci sono solo quelli.
- Venditori: in ordine di nome, senza quote né posizioni. La nuova vendita di un cambio conta nell'incasso di chi la registra, ma non è uno scontrino. Scontrino medio e pezzi si calcolano sugli scontrini come sono stati fatti, senza togliere i resi; con soli resi l'incasso è negativo e le medie sono un trattino.
- Permessi: `/report` con `sales.create`, ognuno i propri numeri; le altre pagine con `reports.all`, i margini anche con `costs.view`. Con il PIN l'amministratore vede i suoi finché non conferma la password (`/report/tutti`). Il CSV è la stessa rotta con `formato=csv`: stessi permessi e stessi conti.
- CSV (`CsvTable`): punto e virgola, virgola nei decimali, UTF-8 con BOM. Un testo che comincia con `=` o simili prende un apostrofo, altrimenti Excel lo eseguirebbe.
- Resi per difetto: da `RatingStats`, solo con `ratings.manage`.
- Dashboard: anomalie e stampe degli ultimi 7 giorni; una cassa aperta da un giorno prima si evidenzia.
- Sotto scorta (`LowStock`, `/sotto-scorta` in Magazzino): una taglia che in negozio ha meno pezzi della soglia. La soglia (`min_stock`) è un numero solo per categoria e vale per ogni taglia; vuota vale quella di sopra, zero nessun avviso. Un prodotto può averne una sua. La migrazione mette 2 (scelta di Alban) sulle categorie principali e 2 è proposto per quelle nuove.
- La soglia si calcola leggendo, non si copia: taglie aggiunte dopo e prodotti spostati seguono da soli. `stock_levels.min_qty`, previsto dalle specifiche, resta vuoto e non si usa. Contano solo gli articoli attivi con almeno un movimento: una taglia mai arrivata non è finita.
- Grafici: `BarList`, barre fatte con Tailwind e il numero sempre scritto. Nessuna libreria nuova. `StatTile` è il riquadro con un numero. `DataTable` accetta `total` e `wide` (schede fino a 1280 px).
- Nei test, `MakesReports` ha `assertReportMatches`: rifà i conti dai documenti e li confronta con report, venditori, margini e chiusure.
- Tempi su MySQL 8.0, con 82.000 righe e 49.000 vendite in due anni: oggi 25 ms, mese 0,1 s, anno 0,75 s, due anni 1,1 s; margini di due anni 0,4 s; dashboard 30 ms. Da 4 a 16 query per pagina, quante che siano le vendite: un test lo controlla. Non servono indici nuovi.
- Provato su MySQL 8.0: 900 operazioni a caso su tre casse in 19 giorni, due volte, e tre casse che vendono, rendono, cambiano e chiudono mentre altri processi leggono il report. Sempre uguali al centesimo.
- Mancano la prova del CSV in un Excel vero e quella su un tablet e un telefono veri.

## Installazione (tappa 16)

- Istruzioni per Alban in `ISTRUZIONI-SERVER.md`, lista delle prove in `PROVA-GENERALE.md`. Nella dashboard l'avviso rimanda alla voce Backup.
- Server: Windows 11, Apache con PHP 8.4 Thread Safe dentro, MySQL 8.4 LTS. Indirizzo di partenza `192.168.1.10`. Niente Herd o XAMPP. Script in `deploy/server`; `deploy/crea-pacchetto.ps1` gira sul PC. Gli script sono in UTF-8 con BOM: senza, Windows PowerShell sbaglia gli accenti.
- Apache e attività girano come `LOCAL SERVICE` (non `SYSTEM`, scritto nella sezione Coda): negli script si usa la sigla `S-1-5-19`, perché il nome cambia con la lingua di Windows.
- L'utente MySQL `sneaker` ha solo SELECT, INSERT, UPDATE e DELETE su `sneaker%`. Migrazioni, ripristino e apertura chiedono ogni volta la password di `root` (`AsksRootPassword`), che non si salva: sul server si usa `app:migrate`, mai `migrate`.
- Comandi: `app:install`, `app:migrate`, `app:backup`, `app:restore`, `app:check-data`, `app:open-shop`, `app:certificate`; `app:admin --password` cambia una password persa.
- `BackupService` è l'unico punto che crea, apre ed elimina i backup: ZIP AES-256 con database, foto, `.env` e i numeri del negozio. `mysqldump --single-transaction` non blocca le casse. Il file si rilegge subito. Senza `DROP TABLE`: può solo riempire un database vuoto.
- Copie: tutte per 30 giorni, poi l'ultima del mese per 12 mesi. `BACKUP_COPIES` accetta più cartelle, ne basta una collegata.
- `BackupStatus` è un file (`storage/app/backup.json`), non una tabella: resta vero dopo un ripristino e con MySQL fermo. Avviso dopo 36 ore, solo a chi ha `settings.manage`.
- `RestoreService` ripristina sempre in un database nuovo `sneaker_AAAAMMGG_HHMMSS`. Per usarlo si scrive il suo nome: cambia `DB_DATABASE` nel `.env`, quello di prima resta.
- `ShopOpeningService` elenca ogni tabella in `KEPT`, `CATALOG` o `CLEARED`: **una tabella nuova va messa lì**, altrimenti un test fallisce. Dopo l'apertura `opened_at` in `settings` fa rifiutare il comando per sempre.
- Certificato: `ShopCertificate`. L'autorità può firmare solo indirizzi di reti private. Il nome del certificato non deve sembrare un indirizzo, altrimenti non è valido.
- Fotocamera: `CameraButton` in `ScanField` e `ProductPicker`. Usa `BarcodeDetector` di Chrome su Android, nessuna libreria (scelta: niente iPhone in negozio). Dove manca il pulsante non compare. Lo stesso codice conta di nuovo solo dopo 1,2 secondi fuori dall'inquadratura. Ruotando il telefono oltre i 768 px la finestra si chiude; il carrello resta.
- Sicurezza: PIN nuovi di 6 cifre (quelli da 4 valgono finché non si cambiano); ogni 5 errori blocco di 1, 5 e poi 15 minuti, tolto da un PIN nuovo; password dopo il PIN chiesta di nuovo dopo 15 minuti fermi. Prima `auth.password_timeout` veniva ignorato e valevano sempre 3 ore. Tolto `uncompromised`, che chiedeva a un sito esterno. In produzione l'app risponde solo all'indirizzo di `APP_URL`.
- Pagina d'errore `errors/500` in italiano: si vede anche con MySQL spento.
- Nei test, `LivesADay` è una giornata intera, `UsesServerFolders` cartelle e `.env` finti. `RestoreTest` gira solo con MySQL: `DB_CONNECTION=mysql DB_DATABASE=sneaker_test php artisan test`, con `mysqldump` nel PATH. Con SQLite risulta saltato.
- Provato su Linux con Apache, PHP 8.4 a thread, HTTPS e MySQL 8.4: tre casse che vendono durante due backup, poi ripristino; MySQL ucciso e Apache riavviato durante le vendite; aggiornamento, interruzione a metà e ritorno indietro; schermate a 375, 768 e 1280 px.
- **Non provato**: tutto ciò che è di Windows (`installa.ps1`, servizi, attività, permessi, firewall, condivisione, riavvio), i certificati e la fotocamera su un Android vero, la chiavetta, la stampa su carta, il lettore 2D, la casella email vera, il CSV in Excel.

## Lingue (tappa 17, in corso)

Italiano e albanese per chi lavora. L'inglese per ora no, ma basterà aggiungere `lang/en.json`.

### Sessioni

- [x] 1. Struttura, scelta della lingua, PIN, accesso, menu, profilo, componenti comuni, errori dei campi, test.
- [x] 2. Venditore: cassa, incasso, sospesi, apertura e chiusura, vendite, resi, articoli, trasferimenti, i suoi report. Con i messaggi del server di queste pagine.
- [ ] 3. Documenti: fatture, note di credito, ricevute, etichette, email, pagina Stampe. Da qui un venditore lavora tutto in albanese.
- [ ] 4. Amministratore: dashboard, carichi, rettifiche, inventari, catalogo, prezzi, fornitori.
- [ ] 5. Amministratore: promozioni, rating, report, CSV, chiusure, utenti, impostazioni. Poi la prova su due casse e l'elenco dei testi per il madrelingua.

### Decisioni di Alban (30/12/2026)

- Ricevute ed email seguono la regola delle fatture: la ricevuta nella lingua di chi incassa, l'email in quella della fattura.
- La lingua della fattura si può cambiare all'incasso: scelta IT / SQ, già sulla lingua di chi incassa. Dopo l'emissione non cambia più.
- Le intestazioni dei CSV si traducono, nella lingua di chi scarica. Nomi e numeri no.
- La lingua si salva con il documento: fatture, etichette (`print_jobs`), vendite e resi per le ricevute. Ristampe, email e note di credito usano quella. I documenti già fatti restano in italiano.
- Partita IVA, Codice fiscale, PEC e Codice destinatario restano in italiano anche in albanese. La dicitura in fondo alla fattura è un dato dell'azienda: non si traduce.
- Date e ore uguali nelle due lingue (30/12/26, 13:38); cambiano solo i nomi di giorni e mesi.

### Come funziona

- Il testo italiano resta nel codice ed è la chiave: `t('Cerca')` nelle pagine, `__('Cerca')` nel server, con le traduzioni in `lang/sq.json`, un file solo per tutti e due. Se manca una traduzione si vede l'italiano. Nessuna libreria.
- Nomi dentro un testo: `t('Pagina :page', { page })`. Mai unire pezzi di frase: in albanese l'ordine cambia. Singolare e plurale: `tn(':count pezzo|:count pezzi', n)` e `trans_choice`. Un link dentro una frase: `rich`.
- Stesso testo, due significati: il contesto tra parentesi quadre in fondo, `Stampa [menu]`. Non si vede mai.
- `ShopTranslator` traduce anche i messaggi di Laravel: dal codice all'italiano di `lang/it`, poi all'altra lingua.
- `SetLanguage` sceglie la lingua a ogni richiesta: quella dell'utente (`users.language`) o, prima dell'accesso, quella appena toccata o l'ultima del dispositivo (cookie `lingua`).
- La lingua fa parte della versione di Inertia: quando cambia, la pagina successiva si ricarica tutta. Per questo `t` si può usare anche fuori dai componenti. `app.blade.php` mette le traduzioni nella pagina: cambiandone una non serve `npm run build`.
- Pagina del PIN: toccando un nome si passa alla sua lingua; persona e cassa scelte restano. IT / SQ vale per chi entra entro 2 minuti e si salva su di lui (`ApplyLanguage`), poi si dimentica.
- Le sedi si mostrano con `Location::title()`, non con `name`.
- Importi e numeri restano sempre in formato `it-IT`.

- Un messaggio non va mai in una costante (`protected const EMPTY`), che non si può tradurre, ma in un metodo (`emptyMessage()` in `QuantitiesRequest`).
- Nelle pagine nuove di report si usa `tn(':count vendita|:count vendite', n)`. `count` di `lib/reports.ts` resta solo per le pagine non ancora tradotte: si toglie nella sessione 5.

### Test

- `SellerLanguageTest`: un venditore in albanese e uno in italiano su due casse, con vendite, resi, trasferimenti, report e CSV.
- `TranslationsTest` legge il codice: fallisce se manca una traduzione, se ce n'è una non più usata, se cambiano i nomi con i due punti o i plurali, se un messaggio del server è fuori da `__()`.
- `npm run check` esegue anche `scripts/check-texts.mjs`, che trova i testi fuori da `t()` nelle pagine.
- `scripts/pending-texts.json` elenca i file ancora da tradurre. Un file tradotto va tolto da lì, altrimenti il controllo fallisce. A fine tappa i due elenchi devono essere vuoti.

### Fatto nella sessione 2

- Tradotti anche il CSV dei report del venditore, le finestre "Incasso" e "Vendita registrata" (comprese le scritte su ricevuta e fattura) e gli avvisi della cassa quando manca la rete.
- `TranslationsTest` saltava per errore ogni file con "actions" o "routes" nel nome, come `form-actions.tsx`: corretto, e aggiunta la traduzione che mancava.
- Pulsanti di `PageHeader`: da tablet vanno a capo se non ci stanno. Gli articoli di un reso sono schede fino a 1280 px. "Para në dorë" sta su una riga anche a 375 px.
- Provato su MySQL 8.0 nel browser: due venditori insieme, uno in albanese su Cassa 1 e uno in italiano su Cassa 2, dall'accesso con il PIN alla chiusura, con sospesi, totale cambiato, cambio, rimborso e trasferimento. 38 schermate per lingua a 375, 768 e 1280 px, senza testi tagliati né italiano nelle pagine in albanese.
- **Non provato**: lettore, tablet e telefono veri. L'albanese nuovo (circa 400 testi) va riletto da un madrelingua.

### Da ricordare

- Sessione 3, ancora in italiano nelle pagine del venditore: dati del cliente e loro errori (`customer-fields.tsx`, `InvoiceFields`), pannelli e invio della fattura (`invoice-panels.tsx`, `send-invoice-dialog.tsx`), pagina "Fai la fattura", messaggi di `PrintService`, `InvoiceService` e `InvoiceMailService`. Per questo un avviso di stampa può essere metà in albanese e metà in italiano.
- I nomi di casse e stampanti (Cassa 1, Ricevute) sono dati: si cambiano in `/casse` e `/stampanti`, non si traducono.
- Sessione 3: gli errori di stampa ed email oggi si salvano già scritti (`print_jobs.error`, `email_logs.error`). Vanno salvati come tipo e dati, così ognuno li legge nella sua lingua; quelli vecchi restano in italiano. Fino ad allora anche `ShopMailService::explain` è in italiano, pure nel recupero password.
- Sessione 4: la nota "Inventario del …" in `stock_movements` resta in italiano nel database; nella pagina Rettifiche il testo si ricava dall'inventario collegato.
- Ricontrollare le schermate a 375, 768 e 1280 px nelle due lingue: l'albanese è spesso più lungo.
- Commercialista, prima di usarle: fatture in albanese e scritte delle etichette viste dai clienti, che in Italia di norma devono esserci almeno in italiano.
- Da chiarire: chi, di madrelingua, rilegge l'albanese prima che lo usino i venditori.

### Parole da usare

Confermate da Alban. Sempre queste, anche nelle frasi.

| Italiano                         | Albanese                          |
| -------------------------------- | --------------------------------- |
| Cassa; apri, chiudi cassa        | Arka; Hap, Mbyll arkën            |
| Chiusura                         | Mbyllja e arkës                   |
| Fondo iniziale                   | Fondi fillestar                   |
| Attesi / Contati                 | Të pritshme / Të numëruara        |
| Differenza; mancano, in più      | Diferenca; Mungojnë, Tepër        |
| Vendita, carrello                | Shitje, Shporta                   |
| Sospeso, in attesa               | Në pritje                         |
| Incasso / Incassa                | Arkëtim / Arkëto                  |
| Contanti, carta, misto           | Para në dorë, Kartë, E përzier    |
| Resto                            | Kusuri                            |
| Ricevuta                         | Kupon shitjeje                    |
| Scontrino medio                  | Vlera mesatare e shitjes          |
| Fattura, nota di credito         | Faturë, Notë krediti              |
| Reso, cambio, rimborso           | Kthim, Ndërrim, Rimbursim         |
| Ripensamento                     | Ndryshim mendimi                  |
| Difetto, difettoso, vendibile    | Defekt, Me defekt, I shitshëm     |
| Negozio, Magazzino, Difettosi    | Dyqani, Magazina, Me defekt       |
| Giacenza, sotto scorta, soglia   | Gjendja, Gjendje e ulët, Minimumi |
| Carico, trasferimento            | Hyrje malli, Transferim           |
| Rettifica, inventario            | Korrigjim, Inventar               |
| Bozza, confermato                | Draft, Konfirmuar                 |
| Pezzo / pezzi                    | copë                              |
| Taglia (anche sull'etichetta)    | Masa                              |
| Etichetta                        | Etiketë                           |
| Prezzo pieno, sconto, promozione | Çmimi i plotë, Ulje, Promocion    |
| Fornitore                        | Furnitor                          |
| IVA, imponibile                  | TVSH, Vlera pa TVSH               |
| Totale                           | Totali                            |
| Annulla (pulsante)               | Anulo                             |
| Venditore, amministratore        | Shitës, Administrator             |

## Rimandato

- Prima dell'apertura: gruppo di continuità (server, router, cassa), seconda chiavetta da tenere a casa, Wi-Fi separato per i clienti.
- Con la rete definitiva: confermare l'indirizzo del server, oppure `rinnova-certificato.ps1 -Indirizzo`.
- Appena si conoscono: modelli e formati veri delle stampanti, da scrivere in `/stampanti`, e chi sviluppa il servizio di stampa.
- Consulente del lavoro, prima dell'apertura: regole sul controllo dei dipendenti per `/report/venditori`. Fino ad allora niente obiettivi, premi o classifiche.
- Da decidere: prelievi e versamenti durante il giorno. Oggi chi toglie contanti dal cassetto trova una differenza alla chiusura.
- Quando c'è la casella vera: scriverla in `/impostazioni`, inviare l'email di prova, provare una fattura e il recupero password.
- Commercialista, prima dell'apertura: nota di credito e ricevuta di reso, regime fiscale, dicitura di cortesia, fattura chiesta dopo la ricevuta. In regime forfettario la fattura va rifatta senza IVA.
- Da decidere: etichette stampate la sera prima con il prezzo di una promozione che comincia domani. Oggi si stampa solo il prezzo di adesso.
- Con molte vendite nello stesso istante, due casse si possono bloccare a vicenda su `stock_levels` (dalla tappa 10): MySQL ne annulla una e l'app riprova da sola. Nelle prove non si è mai persa una vendita.
