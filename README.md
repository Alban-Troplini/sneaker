# Sneaker

Gestione di un negozio di scarpe e abbigliamento: catalogo, magazzino, cassa e fatture.
Laravel, React, Tailwind e MySQL.

## Avvio in sviluppo

```
composer install
npm install
copy .env.example .env
php artisan key:generate
php artisan migrate
npm run build
```

Con Laravel Herd l'app si apre su http://sneaker.test. Mentre si lavora sull'interfaccia: `npm run dev`.

Lo stato dei lavori è in [PROGRESS.md](PROGRESS.md).

Server del negozio: [ISTRUZIONI-SERVER.md](ISTRUZIONI-SERVER.md) e [PROVA-GENERALE.md](PROVA-GENERALE.md).
