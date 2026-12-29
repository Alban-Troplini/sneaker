<?php

namespace App\Services;

use App\Enums\PriceKind;
use App\Models\PriceHistory;
use App\Models\Product;
use App\Models\User;
use App\Models\Variant;
use App\Support\LowestPrice;
use App\Support\PriceQuote;
use App\Support\PromotionScope;
use App\Support\PromotionTimeline;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Unico punto che legge il prezzo valido e che scrive prezzi e storico.
 *
 * Il listino sta in `products` e `variants`. Gli sconti stanno solo nello
 * storico: quando si salva una promozione, qui si scrivono subito le righe con
 * l'ora di inizio e di fine, e si riscrivono quelle future se cambia qualcosa.
 * Il prezzo di adesso è la riga che contiene l'ora di adesso.
 *
 * Una riga senza variante vale per le varianti senza un prezzo loro; una
 * variante con un prezzo suo guarda solo le righe sue.
 *
 * Ordine dei blocchi: `price_lock`, varianti in ordine di id, prodotti, storico,
 * promozioni. Da varianti in poi è quello di SaleService.
 */
class PricingService
{
    /** I giorni prima della promozione in cui si cerca il prezzo più basso. */
    public const LOWEST_DAYS = 30;

    /** Se due operazioni si bloccano a vicenda, MySQL ne annulla una: si riprova. */
    private const ATTEMPTS = 3;

    private const INDEX = 'price_history_product_id_variant_id_valid_from_index';

    /** Prodotti da ricalcolare in una volta. */
    private const CHUNK = 500;

    public function priceCents(Variant $variant): int
    {
        return $this->quote($variant)->cents;
    }

    public function quote(Variant $variant): PriceQuote
    {
        return $this->quotes([$variant])[$variant->id];
    }

    /**
     * I prezzi di adesso di più varianti, con il prodotto già caricato.
     *
     * @param  iterable<Variant>  $variants
     * @return array<int, PriceQuote> per id della variante
     */
    public function quotes(iterable $variants): array
    {
        $variants = [...$variants];

        return $this->quotesFrom($variants, $this->running($this->productIds($variants), now()));
    }

    /**
     * I prezzi per vendere, dentro la transazione della vendita e con varianti e
     * prodotti già bloccati. Si rilegge con un blocco, altrimenti MySQL darebbe
     * lo storico di prima della fila. Manca il nome della promozione, che
     * servirebbe un blocco in più.
     *
     * @param  iterable<Variant>  $variants
     * @param  CarbonInterface  $moment  l'ora della vendita, letta dopo i blocchi
     * @return array<int, PriceQuote> per id della variante
     */
    public function quotesForSale(iterable $variants, CarbonInterface $moment): array
    {
        $variants = [...$variants];

        return $this->quotesFrom($variants, $this->running($this->productIds($variants), $moment, lock: true));
    }

    /**
     * I prezzi di adesso dei modelli, cioè delle varianti senza un prezzo loro.
     *
     * @param  iterable<Product>  $products
     * @return array<int, PriceQuote> per id del prodotto
     */
    public function productQuotes(iterable $products): array
    {
        $products = [...$products];
        $running = $this->running(array_map(fn (Product $product) => $product->id, $products), now());
        $quotes = [];

        foreach ($products as $product) {
            $quotes[$product->id] = $this->makeQuote($product->base_price_cents, $running[self::target($product->id, null)] ?? null);
        }

        return $quotes;
    }

    /**
     * I prezzi che valevano in un certo momento, promozioni comprese, letti dallo
     * storico. Le date sono al secondo: di un cambio fatto a mano proprio in
     * quello si dà il prezzo di prima, mentre una promozione comincia e finisce
     * nel suo secondo esatto. Una variante di cui lo storico non dice niente non
     * c'è nel risultato.
     *
     * @param  array<int, Variant>  $variants
     * @return array<int, int> centesimi per id della variante
     */
    public function pricesAt(array $variants, CarbonInterface $moment): array
    {
        $rows = $this->historyOf($this->productIds($variants), $moment, $moment);
        $prices = [];

        foreach ($variants as $variant) {
            $price = $this->effective(
                $rows[$variant->product_id] ?? [],
                $variant->id,
                fn (PriceHistory $row) => $row->covered($moment),
            );

            if ($price !== null) {
                $prices[$variant->id] = $price;
            }
        }

        return $prices;
    }

    /**
     * Per gli articoli in promozione adesso, il prezzo più basso dei 30 giorni
     * prima del suo inizio. Manca se l'articolo non è in promozione o se prima
     * non era in vendita.
     *
     * @param  iterable<Variant>  $variants
     * @return array<int, LowestPrice> per id della variante
     */
    public function lowest(iterable $variants): array
    {
        $variants = [...$variants];
        $found = $this->lowestOf(array_map(fn (Variant $variant) => [
            $variant->product_id,
            $variant->id,
            $variant->price_cents !== null,
        ], $variants));

        return array_combine(
            array_map(fn (int $index) => $variants[$index]->id, array_keys($found)),
            $found,
        );
    }

    /**
     * Come `lowest`, per i modelli.
     *
     * @param  iterable<Product>  $products
     * @return array<int, LowestPrice> per id del prodotto
     */
    public function productLowest(iterable $products): array
    {
        $products = [...$products];
        $found = $this->lowestOf(array_map(fn (Product $product) => [$product->id, null, false], $products));

        return array_combine(
            array_map(fn (int $index) => $products[$index]->id, array_keys($found)),
            $found,
        );
    }

    /**
     * Il prezzo più basso nei 30 giorni prima di un momento, anche futuro: allora
     * contano il listino di adesso e le altre promozioni già decise.
     *
     * @param  array<int, int>  $productIds
     * @param  int|null  $except  la promozione che si sta scrivendo, da non contare
     * @return Closure(int, int|null): (LowestPrice|null) da chiamare con prodotto e variante
     */
    public function lowestBefore(array $productIds, CarbonInterface $start, ?int $except = null): Closure
    {
        $start = CarbonImmutable::instance($start);
        $rows = $this->historyOf($productIds, $start->subDays(self::LOWEST_DAYS), $start);

        return fn (int $productId, ?int $variantId) => $this->lowestIn($rows[$productId] ?? [], $variantId, $start, $except);
    }

    /**
     * Esegue una modifica che cambia i prezzi, una alla volta. Va usato come
     * transazione più esterna e il lavoro deve poter ripartire da capo.
     *
     * @template Result
     *
     * @param  Closure(): Result  $work
     * @return Result
     */
    public function change(Closure $work): mixed
    {
        return DB::transaction(function () use ($work): mixed {
            // Il blocco è la prima lettura: chi era in fila vede già il lavoro di chi è passato prima.
            DB::table('settings')->where('key', 'price_lock')->lockForUpdate()->value('id');

            return $work();
        }, self::ATTEMPTS);
    }

    /**
     * Blocca i prodotti e tutte le loro varianti, nello stesso ordine delle
     * vendite. Va chiamato dentro `change`, prima di scrivere sui prodotti.
     *
     * @param  array<int, int>  $productIds
     */
    public function lock(array $productIds): void
    {
        $this->requireTransaction();

        // Prima gli id, poi i blocchi: così l'ordine è sempre quello degli id.
        $variantIds = [];

        foreach (array_chunk($productIds, self::CHUNK) as $ids) {
            array_push($variantIds, ...Variant::query()->whereIn('product_id', $ids)->pluck('id')->all());
        }

        sort($variantIds);
        sort($productIds);

        foreach (array_chunk($variantIds, self::CHUNK) as $ids) {
            Variant::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->pluck('id');
        }

        foreach (array_chunk($productIds, self::CHUNK) as $ids) {
            Product::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->pluck('id');
        }
    }

    /**
     * Vale anche per un prodotto nuovo, che viene salvato qui con il suo primo prezzo.
     */
    public function setBasePrice(Product $product, int $cents, User $user): void
    {
        $this->change(function () use ($product, $cents, $user): void {
            if ($product->exists) {
                $this->lock([$product->id]);
                // Con la riga bloccata, due modifiche insieme non lasciano due prezzi in vigore.
                $current = Product::query()->lockForUpdate()->findOrFail($product->id);

                if ($current->base_price_cents === $cents) {
                    return;
                }

                $current->forceFill(['base_price_cents' => $cents])->save();
                $product->refresh();
            } else {
                $product->forceFill(['base_price_cents' => $cents])->save();
            }

            $now = now();
            $this->record($product->id, null, $cents, $user, $now);
            $this->syncPromotions([$product->id], $user, $now);
        });
    }

    /**
     * Senza importo la variante torna al prezzo del modello.
     */
    public function setVariantPrice(Variant $variant, ?int $cents, User $user): void
    {
        $this->change(function () use ($variant, $cents, $user): void {
            $this->lock([$variant->product_id]);
            $current = Variant::query()->lockForUpdate()->findOrFail($variant->id);

            if ($current->price_cents === $cents) {
                return;
            }

            $current->forceFill(['price_cents' => $cents])->save();
            $variant->refresh();

            $now = now();
            $this->record($current->product_id, $current->id, $cents, $user, $now);
            $this->syncPromotions([$current->product_id], $user, $now);
        });
    }

    /**
     * Riscrive nello storico i prezzi scontati da adesso in poi. Va chiamato ogni
     * volta che cambia qualcosa da cui dipendono: promozioni, listino, categoria
     * di un prodotto, posto di una categoria. Ciò che è già passato non si tocca.
     * I prodotti devono essere già bloccati con `lock`.
     *
     * @param  array<int, int>  $productIds
     * @param  CarbonInterface|null  $now  lo stesso istante scritto nel resto della modifica
     */
    public function syncPromotions(array $productIds, User $user, ?CarbonInterface $now = null): void
    {
        $this->requireTransaction();
        $now = CarbonImmutable::instance($now ?? now())->startOfSecond();
        $scope = new PromotionScope($now);

        foreach (array_chunk($productIds, self::CHUNK) as $ids) {
            $this->syncChunk($ids, $scope, $user, $now);
        }
    }

    /**
     * @param  array<int, int>  $productIds
     */
    private function syncChunk(array $productIds, PromotionScope $scope, User $user, CarbonImmutable $now): void
    {
        $products = Product::query()->whereKey($productIds)->orderBy('id')->lockForUpdate()->get();
        $own = Variant::query()->whereIn('product_id', $productIds)->whereNotNull('price_cents')->get()->groupBy('product_id');
        $written = PriceHistory::query()
            ->whereIn('product_id', $productIds)
            ->where('kind', PriceKind::Promotion)
            ->where('valid_to', '>', $now->subDay())
            // Senza blocco: lo storico lo scrive solo chi ha già `price_lock`.
            ->get()
            ->filter(fn (PriceHistory $row) => $row->valid_to?->gt($now) === true)
            ->groupBy(fn (PriceHistory $row) => self::target($row->product_id, $row->variant_id));
        $new = [];
        $old = [];

        foreach ($products as $product) {
            $promotions = $scope->of($product);
            $targets = [[null, $product->base_price_cents]];

            foreach ($own->get($product->id) ?? [] as $variant) {
                $targets[] = [$variant->id, (int) $variant->price_cents];
            }

            foreach ($targets as [$variantId, $listCents]) {
                $rows = $written->pull(self::target($product->id, $variantId));
                $wanted = PromotionTimeline::of($listCents, $promotions, $now);

                foreach ($rows ?? [] as $row) {
                    $match = array_find_key($wanted, fn (array $piece) => $row->promotion_id === $piece['promotion_id']
                        && $row->price_cents === $piece['price_cents']
                        && $row->valid_from->max($now)->eq($piece['from']));

                    if ($match === null) {
                        $old[] = $row;

                        continue;
                    }

                    // È già giusta: al massimo cambia la fine.
                    if (! $wanted[$match]['to']->eq($row->valid_to)) {
                        $row->update(['valid_to' => $wanted[$match]['to']]);
                    }

                    unset($wanted[$match]);
                }

                foreach ($wanted as $piece) {
                    $new[] = [
                        'product_id' => $product->id,
                        'variant_id' => $variantId,
                        'price_cents' => $piece['price_cents'],
                        'kind' => PriceKind::Promotion->value,
                        'promotion_id' => $piece['promotion_id'],
                        'valid_from' => $piece['from'],
                        'valid_to' => $piece['to'],
                        'user_id' => $user->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        // Restano le righe delle varianti che non hanno più un prezzo loro.
        $this->end([...$old, ...$written->flatten()->all()], $now);

        foreach (array_chunk($new, self::CHUNK) as $rows) {
            PriceHistory::query()->insert($rows);
        }
    }

    /**
     * Un prezzo già cominciato si chiude adesso; uno futuro non è mai valso, e
     * si toglie.
     *
     * @param  array<int, PriceHistory>  $rows
     */
    private function end(array $rows, CarbonImmutable $now): void
    {
        $begun = array_filter($rows, fn (PriceHistory $row) => $row->valid_from->lte($now));
        $future = array_filter($rows, fn (PriceHistory $row) => $row->valid_from->gt($now));

        foreach (array_chunk(array_column($begun, 'id'), self::CHUNK) as $ids) {
            PriceHistory::query()->whereKey($ids)->update(['valid_to' => $now, 'updated_at' => $now]);
        }

        foreach (array_chunk(array_column($future, 'id'), self::CHUNK) as $ids) {
            PriceHistory::query()->whereKey($ids)->delete();
        }
    }

    /**
     * Chiude il prezzo di listino in vigore e, se ce n'è uno nuovo, lo apre nello stesso istante.
     */
    private function record(int $productId, ?int $variantId, ?int $cents, User $user, CarbonInterface $now): void
    {
        // Prima gli id: aggiornando con una ricerca, MySQL bloccherebbe anche righe di altri prodotti.
        $open = PriceHistory::query()
            ->where('product_id', $productId)
            ->where('variant_id', $variantId)
            ->where('kind', PriceKind::List)
            ->whereNull('valid_to')
            ->pluck('id');

        PriceHistory::query()->whereKey($open)->update(['valid_to' => $now, 'updated_at' => $now]);

        if ($cents === null) {
            return;
        }

        PriceHistory::create([
            'product_id' => $productId,
            'variant_id' => $variantId,
            'price_cents' => $cents,
            'kind' => PriceKind::List,
            'valid_from' => $now,
            'user_id' => $user->id,
        ]);
    }

    /**
     * Gli sconti in vigore in un certo momento.
     *
     * @param  array<int, int>  $productIds
     * @return array<string, PriceHistory> per `target`
     */
    private function running(array $productIds, CarbonInterface $moment, bool $lock = false): array
    {
        $moment = CarbonImmutable::instance($moment);
        $query = PriceHistory::query()
            ->where('kind', PriceKind::Promotion)
            // Un giorno di margine: nel database l'ora ripetuta di ottobre non si distingue, qui sotto sì.
            ->where('valid_from', '<=', $moment->addDay())
            ->where('valid_to', '>', $moment->subDay())
            ->orderBy('id');

        // Con il blocco si legge un prodotto per volta e sempre dall'indice: su un
        // elenco, o in una tabella ancora piccola, MySQL bloccherebbe anche righe
        // di altri prodotti, che possono servire a chi ne sta cambiando il prezzo.
        $rows = $lock
            ? collect($productIds)->sort()->flatMap(fn (int $id) => $query->clone()->forceIndex(self::INDEX)->where('product_id', $id)->sharedLock()->get())
            : $query->with('promotion')->whereIn('product_id', $productIds)->get();

        return $rows
            ->filter(fn (PriceHistory $row) => $row->covers($moment))
            ->keyBy(fn (PriceHistory $row) => self::target($row->product_id, $row->variant_id))
            ->all();
    }

    /**
     * @param  array<int, Variant>  $variants
     * @param  array<string, PriceHistory>  $running
     * @return array<int, PriceQuote>
     */
    private function quotesFrom(array $variants, array $running): array
    {
        $quotes = [];

        foreach ($variants as $variant) {
            $own = $variant->price_cents !== null;
            $quotes[$variant->id] = $this->makeQuote(
                $variant->price_cents ?? $variant->product->base_price_cents,
                $running[self::target($variant->product_id, $own ? $variant->id : null)] ?? null,
            );
        }

        return $quotes;
    }

    private function makeQuote(int $listCents, ?PriceHistory $row): PriceQuote
    {
        if ($row === null || $row->price_cents >= $listCents) {
            return new PriceQuote($listCents, $listCents);
        }

        $name = $row->relationLoaded('promotion') ? $row->promotion?->name : null;

        return new PriceQuote($listCents, $row->price_cents, $row->promotion_id, $name);
    }

    /**
     * @param  array<int, array{int, int|null, bool}>  $articles  prodotto, variante e se ha un prezzo suo
     * @return array<int, LowestPrice> con le chiavi di partenza
     */
    private function lowestOf(array $articles): array
    {
        $now = now();
        $running = $this->running(array_values(array_unique(array_column($articles, 0))), $now);
        $current = array_filter(array_map(
            fn (array $article) => $running[self::target($article[0], $article[2] ? $article[1] : null)] ?? null,
            $articles,
        ));

        if ($current === []) {
            return [];
        }

        // L'inizio è quando la promozione ha cominciato a valere per quel modello,
        // anche se poi il listino è cambiato o un'altra è stata più conveniente per un po'.
        $starts = PriceHistory::query()
            ->whereIn('promotion_id', array_unique(array_map(fn (PriceHistory $row) => $row->promotion_id, $current)))
            ->whereIn('product_id', array_unique(array_map(fn (PriceHistory $row) => $row->product_id, $current)))
            ->orderBy('valid_from')
            ->get(['id', 'product_id', 'promotion_id', 'valid_from'])
            ->groupBy(fn (PriceHistory $row) => "{$row->promotion_id}-{$row->product_id}")
            ->map(fn (Collection $rows) => $rows->min('valid_from'));
        $rows = $this->historyOf(
            array_values(array_unique(array_map(fn (PriceHistory $row) => $row->product_id, $current))),
            CarbonImmutable::instance($starts->min())->subDays(self::LOWEST_DAYS),
            CarbonImmutable::instance($starts->max()),
        );

        $lowest = [];

        foreach ($current as $index => $row) {
            $start = CarbonImmutable::instance($starts["{$row->promotion_id}-{$row->product_id}"]);
            $lowest[$index] = $this->lowestIn($rows[$row->product_id] ?? [], $articles[$index][1], $start);
        }

        return array_filter($lowest);
    }

    /**
     * Il prezzo più basso tra quelli praticati nei 30 giorni prima dell'inizio.
     * Il prezzo cambia solo dove una riga comincia o finisce: basta guardare lì.
     *
     * @param  array<int, PriceHistory>  $rows  storico del modello
     */
    private function lowestIn(array $rows, ?int $variantId, CarbonImmutable $start, ?int $except = null): ?LowestPrice
    {
        $from = $start->subDays(self::LOWEST_DAYS);
        $moments = [$from->getTimestamp() => $from];

        foreach ($rows as $row) {
            foreach ([$row->valid_from, $row->valid_to] as $moment) {
                if ($moment !== null && $moment->gt($from) && $moment->lt($start)) {
                    $moments[$moment->getTimestamp()] = $moment;
                }
            }
        }

        ksort($moments);
        $lowest = null;
        $since = null;

        foreach ($moments as $moment) {
            $price = $this->effective(
                $rows,
                $variantId,
                fn (PriceHistory $row) => $row->covers($moment) && ($except === null || $row->promotion_id !== $except),
            );

            if ($price !== null) {
                $since ??= $moment;
                $lowest = min($lowest ?? $price, $price);
            }
        }

        return $lowest === null ? null : new LowestPrice($lowest, $since->eq($from) ? null : $since);
    }

    /**
     * Il prezzo da pagare secondo le righe valide in un certo momento: il listino
     * della variante o, se manca, quello del modello, e il suo sconto.
     *
     * @param  array<int, PriceHistory>  $rows
     * @param  callable(PriceHistory): bool  $valid
     */
    private function effective(array $rows, ?int $variantId, callable $valid): ?int
    {
        $list = [];
        $promotion = [];

        foreach ($rows as $row) {
            if (($row->variant_id === null || $row->variant_id === $variantId) && $valid($row)) {
                $key = $row->variant_id ?? 0;

                if ($row->kind === PriceKind::List) {
                    $list[$key] = $row->price_cents;
                } else {
                    $promotion[$key] = min($promotion[$key] ?? $row->price_cents, $row->price_cents);
                }
            }
        }

        $key = $variantId !== null && isset($list[$variantId]) ? $variantId : 0;

        return isset($list[$key]) ? min($list[$key], $promotion[$key] ?? $list[$key]) : null;
    }

    /**
     * Le righe che toccano un periodo, dalla più vecchia.
     *
     * @param  array<int, int>  $productIds
     * @return array<int, array<int, PriceHistory>> per id del prodotto
     */
    private function historyOf(array $productIds, CarbonInterface $from, CarbonInterface $to): array
    {
        $grouped = [];

        foreach (array_chunk($productIds, self::CHUNK) as $ids) {
            $rows = PriceHistory::query()
                ->whereIn('product_id', $ids)
                ->where('valid_from', '<=', $to->copy()->addDay())
                ->where(fn (Builder $query) => $query->whereNull('valid_to')->orWhere('valid_to', '>=', $from->copy()->subDay()))
                ->orderBy('valid_from')
                ->orderBy('id')
                ->get();

            foreach ($rows as $row) {
                $grouped[$row->product_id][] = $row;
            }
        }

        return $grouped;
    }

    /**
     * @param  array<int, Variant>  $variants
     * @return array<int, int>
     */
    private function productIds(array $variants): array
    {
        return array_values(array_unique(array_map(fn (Variant $variant) => $variant->product_id, $variants)));
    }

    private static function target(int $productId, ?int $variantId): string
    {
        return "{$productId}-".($variantId ?? 0);
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('I prezzi si cambiano solo dentro una transazione.');
        }
    }
}
