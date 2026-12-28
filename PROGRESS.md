# Avanzamento

Specifiche: https://claude.ai/artifact/9fXsTV5FzrHeThonPA5Z31

**Prossimo passo: tappa 1, Accessi**

## Tappe

- [x] 0. Base
- [ ] 1. Accessi
- [ ] 2. Catalogo
- [ ] 3. Varianti e QR
- [ ] 4. Prezzi
- [ ] 5. Fornitori
- [ ] 6. Carichi
- [ ] 7. Sedi
- [ ] 8. Stampa
- [ ] 9. Carrello
- [ ] 10. Vendita
- [ ] 11. Fatture
- [ ] 12. Resi e cambi
- [ ] 13. Promozioni
- [ ] 14. Rating
- [ ] 15. Report
- [ ] 16. Installazione

## Come lavorare

- Progetto in `C:\Users\alban\Herd\sneaker`, aperto su http://sneaker.test. Serve PHP 8.4 o superiore.
- Una tappa per chat. Alla fine: test, controllo a 375, 768 e 1280 px, questo file, commit.
- Claude scrive i file; Alban esegue i comandi `php`, `npm` e `git push` sul PC.
- Controlli: `php artisan test`, `npm run check`, `npm run types:check`, `npm run build`.

## Decisioni

- Base: kit ufficiale Laravel 13 con React, TypeScript, Inertia, Tailwind 4 e accesso con Fortify.
- Lingua italiana e fuso `Europe/Rome`. I messaggi stanno in `lang/it`; le regole mancanti restano in inglese.
- Caratteri di sistema: nessun download da internet, in fase di build o di uso.
- Colori nel tema di `resources/css/app.css`; nessun altro CSS.
- Pulsanti, campi e menu a tendina sono alti 44 px sui dispositivi touch (`pointer-coarse:`).
- Importi in centesimi interi, mostrati con `formatCents` di `resources/js/lib/format.ts`.
- I test usano SQLite in memoria. Dalla tappa 10 le prove con due casse vanno fatte su MySQL, perché SQLite non gestisce i lock di riga.

## Componenti comuni

`PageHeader`, `DataTable` (schede su telefono), `FormField`, `ConfirmDialog`, `EmptyState`.
Si vedono con dati di esempio su `/componenti`, solo in sviluppo. I componenti di base sono in `resources/js/components/ui`.

## Da fare nella tappa 1

- Togliere la registrazione pubblica: gli account li crea l'amministratore. Finché c'è, l'app non va usata fuori dal PC di sviluppo.
- Decidere se tenere passkey, verifica email e doppio fattore del kit.
- Tradurre le pagine del kit ancora in inglese: registrazione, recupero password, profilo, sicurezza.
- Campi `role_id`, `pin_hash` e `active` sugli utenti; email facoltativa per i venditori.

## Rimandato

- Tappa 16: utente MySQL dedicato con password al posto di `root`.
