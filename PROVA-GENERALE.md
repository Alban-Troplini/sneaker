# Prova generale

Una giornata intera sui dispositivi veri, dopo l'installazione e **prima** di `app:open-shop`. Spunta ogni riga; se il risultato è diverso, fermati e annotalo.

## Dispositivi

- [ ] Ogni PC e tablet apre `https://192.168.1.10` senza avvisi
- [ ] Dai dati mobili del telefono l'indirizzo **non** si apre
- [ ] Lettore 2D: in Cassa legge un'etichetta e aggiunge un pezzo; tre letture veloci, tre pezzi
- [ ] Lettore 2D su una ricevuta, in Resi: si apre la vendita giusta
- [ ] Android, pulsante della fotocamera in Cassa: chiede il permesso, legge, vibra, aggiunge un pezzo
- [ ] Stesso QR fermo davanti alla fotocamera: aggiunge **un solo** pezzo
- [ ] Fotocamera negata: compare la spiegazione e il campo funziona ancora
- [ ] Su un PC Windows il pulsante della fotocamera di solito non compare: è giusto così

Se su un Android il pulsante non compare: aggiorna Chrome e Google Play Services e controlla che l'indirizzo cominci con `https`.

## Mattina

- [ ] Entra con il PIN, scegli la cassa, aprila con 100,00 € di fondo
- [ ] Carico: 10 pezzi a 40,00 €. In Costi il costo medio è 40,00 €
- [ ] Etichette del carico: ne escono 10, leggibili, della misura giusta; il lettore le legge
- [ ] Trasferisci 6 pezzi in negozio: la ricerca dice "6 in negozio, 4 in magazzino"

## Vendite

- [ ] Contanti, con 100 € per un articolo da 89,90 €: resto 10,10 €, ricevuta su carta con QR leggibile
- [ ] Carta: gli attesi in contanti non cambiano
- [ ] Mista: la somma delle due parti è il totale
- [ ] Promozione del 20% che comincia tra 5 minuti: prima prezzo pieno, dopo 71,92 €, senza fare altro
- [ ] Fattura con stampa ed email: numero 1, A4 leggibile, email arrivata con il PDF (guarda anche nello spam)
- [ ] Email di prova e recupero password dalla casella vera
- [ ] Reso in contanti: attesi giù dell'importo, pezzo di nuovo in negozio
- [ ] Cambio con un articolo più caro: si paga solo la differenza
- [ ] Reso della vendita con fattura: nasce la nota di credito numero 1

## Sera

- [ ] Rettifica di un pezzo con motivo; inventario del magazzino con una differenza: la giacenza diventa quella contata
- [ ] Chiusura con 1 € in meno: differenza di 1,00 € in Chiusure e in Anomalie
- [ ] Report di oggi: i totali coincidono con le chiusure
- [ ] CSV del report in Excel: colonne separate, accenti giusti, importi che si sommano
- [ ] `artisan app:check-data`: "Tutti i conti tornano"

## Guasti

| Fatto | Prova                                                       | Cosa deve succedere                                                                                             |
| ----- | ----------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- |
| [ ]   | Stacca internet dal router, poi vendi con fattura per email | La vendita si chiude. In Fatture l'email è "in attesa" e parte entro un paio di minuti da quando torna internet |
| [ ]   | Togli la rete alla cassa e leggi un articolo                | Avviso che resta. Tornata la rete, "Ho capito" mostra il carrello vero                                          |
| [ ]   | Togli la rete e premi Incassa, poi rimettila e ripremi      | Una sola vendita e una sola ricevuta                                                                            |
| [ ]   | Spegni la stampante e vendi                                 | La vendita vale. Dopo 2 minuti la stampa si segnala; accesa la stampante, esce o si ripete da Stampe            |
| [ ]   | Chiudi la console app e vendi                               | Come sopra; riaprendola, le stampe in attesa escono                                                             |
| [ ]   | Rinomina `C:\scontrini` e vendi                             | La vendita vale, l'errore di stampa è spiegato. Rimesso il nome, la ricevuta si ristampa                        |
| [ ]   | Riavvia il server mentre stai incassando                    | In Vendite la vendita c'è tutta o non c'è. Dopo 2 minuti si lavora di nuovo, senza toccare il server            |
| [ ]   | Disattiva l'attività "Sneaker coda" e invia una fattura     | Dopo 10 minuti Fatture avvisa. Riattivata, l'email parte                                                        |
| [ ]   | Stacca la chiavetta e avvia "Sneaker backup"                | Backup sul server riuscito; l'avviso compare quando l'ultima copia ha più di 36 ore                             |
| [ ]   | Spegni il PC prima delle 20:45 e riaccendilo la mattina     | Entro qualche minuto c'è un backup nuovo                                                                        |

## Ripristino

- [ ] Fai un backup, poi `artisan app:restore` di quel file. Le due colonne sono uguali e tutto torna. Premi Invio
- [ ] `artisan app:check-data` con il nome del database creato, a casse ferme: "I due database sono identici"
- [ ] Apri un backup dalla chiavetta con 7-Zip e la password **scritta su carta**: si apre

Se tutto è spuntato: `artisan app:open-shop`, capitolo 6 delle istruzioni.
