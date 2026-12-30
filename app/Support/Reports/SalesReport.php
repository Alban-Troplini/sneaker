<?php

namespace App\Support\Reports;

use App\Enums\PaymentMethod;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Unico punto che somma vendite, resi e pagamenti: pagine, dashboard, CSV e
 * controllo con le chiusure usano questi numeri. Legge e basta.
 *
 * Una vendita conta quando è fatta, un reso quando è registrato: conta il giorno,
 * non la cassa né la sua chiusura. Il costo di ogni domanda è sempre lo stesso
 * numero di query, quanti che siano giorni, venditori o vendite.
 */
class SalesReport
{
    /**
     * Quando conta un reso. In un cambio è l'ora della nuova vendita, salvata un
     * attimo dopo nella stessa operazione: a cavallo della mezzanotte le due metà
     * finirebbero in due giorni diversi, uno con un buco e l'altro con un incasso
     * mai avvenuto.
     */
    private const RETURN_MOMENT = 'coalesce(exchange_sales.sold_at, returns.returned_at)';

    /**
     * Tutte le letture di una pagina vedono lo stesso momento, anche se intanto
     * si vende: su MySQL una transazione legge sempre i dati della sua prima
     * lettura. Non blocca niente, quindi le casse non aspettano.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    public static function snapshot(Closure $read): mixed
    {
        return DB::transaction($read);
    }

    /** Un totale solo, per i confronti e la dashboard. */
    public function total(DateRange $range, ?int $sellerId = null): Figures
    {
        return $this->grouped($range, "'totale'", "'totale'", $sellerId)['totale'] ?? new Figures;
    }

    /**
     * Per giorno, ora o mese: vedi `Timeline`.
     *
     * @param  7|10|13  $length  quanti caratteri della data tenere: 13 l'ora, 10 il giorno, 7 il mese
     * @return array<string, Figures>
     */
    public function byMoment(DateRange $range, int $length, ?int $sellerId = null): array
    {
        return $this->grouped($range, "substr(sales.sold_at, 1, {$length})", 'substr('.self::RETURN_MOMENT.", 1, {$length})", $sellerId, money: $sellerId === null);
    }

    /**
     * Per venditore. Il reso si toglie a chi aveva fatto la vendita, chiunque lo
     * registri; la nuova vendita di un cambio è di chi la registra.
     *
     * @return array<int, Figures> per id
     */
    public function bySeller(DateRange $range): array
    {
        return $this->grouped($range, 'sales.user_id', 'returns.seller_id');
    }

    /**
     * Per apertura di cassa, con il denaro.
     *
     * @param  DateRange|null  $range  da sempre, se manca
     * @param  list<int>|null  $sessionIds  tutte, se manca
     * @return array<int, Figures> per id dell'apertura
     */
    public function bySession(?DateRange $range, ?array $sessionIds = null): array
    {
        return $this->grouped($range, 'sales.register_session_id', 'returns.register_session_id', sessionIds: $sessionIds, money: true, pieces: false);
    }

    /**
     * Le vendite del periodo, con `exchanged_from` per riconoscere quelle nate da un cambio.
     *
     * @param  list<int>|null  $sessionIds
     */
    public function salesIn(?DateRange $range, ?int $sellerId = null, ?array $sessionIds = null): Builder
    {
        return DB::table('sales')
            ->leftJoin('returns as exchanged_from', 'exchanged_from.exchange_sale_id', '=', 'sales.id')
            ->when($range, fn (Builder $query, DateRange $range) => $query
                ->where('sales.sold_at', '>=', $range->from)
                ->where('sales.sold_at', '<', $range->to))
            ->when($sellerId !== null, fn (Builder $query) => $query->where('sales.user_id', $sellerId))
            ->when($sessionIds !== null, fn (Builder $query) => $query->whereIn('sales.register_session_id', $sessionIds ?? []));
    }

    /**
     * I resi del periodo.
     *
     * @param  list<int>|null  $sessionIds
     */
    public function returnsIn(?DateRange $range, ?int $sellerId = null, ?array $sessionIds = null): Builder
    {
        return DB::table('returns')
            ->leftJoin('sales as exchange_sales', 'exchange_sales.id', '=', 'returns.exchange_sale_id')
            ->when($range, fn (Builder $query, DateRange $range) => $query
                // Un'ora di margine perché l'indice trovi anche i cambi a cavallo dell'inizio.
                ->where('returns.returned_at', '>=', $range->from->subHour())
                ->where('returns.returned_at', '<', $range->to)
                ->whereRaw(self::RETURN_MOMENT.' >= ?', [$range->from])
                ->whereRaw(self::RETURN_MOMENT.' < ?', [$range->to]))
            ->when($sellerId !== null, fn (Builder $query) => $query->where('returns.seller_id', $sellerId))
            ->when($sessionIds !== null, fn (Builder $query) => $query->whereIn('returns.register_session_id', $sessionIds ?? []));
    }

    /**
     * @param  literal-string  $saleKey  espressione SQL scritta qui dentro, mai presa dalla richiesta
     * @param  literal-string  $returnKey
     * @param  list<int>|null  $sessionIds
     * @return array<array-key, Figures>
     */
    private function grouped(?DateRange $range, string $saleKey, string $returnKey, ?int $sellerId = null, ?array $sessionIds = null, bool $money = false, bool $pieces = true): array
    {
        $sales = $this->salesIn($range, $sellerId, $sessionIds)
            ->selectRaw("{$saleKey} as report_key, count(*) as sales, count(exchanged_from.id) as exchanges, sum(sales.total_cents) as sold")
            ->selectRaw('sum(case when exchanged_from.id is null then sales.total_cents else 0 end) as receipts')
            ->groupBy('report_key')
            ->get()
            ->keyBy('report_key');

        $returns = $this->returnsIn($range, $sellerId, $sessionIds)
            ->selectRaw("{$returnKey} as report_key, count(*) as returns, sum(returns.total_cents) as returned")
            ->groupBy('report_key')
            ->get()
            ->keyBy('report_key');

        $sold = ! $pieces ? collect() : $this->salesIn($range, $sellerId, $sessionIds)
            ->join('sale_lines', 'sale_lines.sale_id', '=', 'sales.id')
            ->whereNull('exchanged_from.id')
            ->selectRaw("{$saleKey} as report_key, sum(sale_lines.qty) as pieces")
            ->groupBy('report_key')
            ->pluck('pieces', 'report_key');

        $in = $money ? $this->payments($this->salesIn($range, $sellerId, $sessionIds)->join('payments', 'payments.sale_id', '=', 'sales.id'), $saleKey) : [];
        $out = $money ? $this->payments($this->returnsIn($range, $sellerId, $sessionIds)->join('payments', 'payments.return_id', '=', 'returns.id'), $returnKey) : [];

        $figures = [];

        foreach ($sales->keys()->concat($returns->keys())->unique()->sort() as $key) {
            $sale = $sales->get($key);
            $return = $returns->get($key);
            $figures[$key] = new Figures(
                (int) ($sale->sales ?? 0),
                (int) ($sale->exchanges ?? 0),
                (int) ($sale->sold ?? 0),
                (int) ($sale->receipts ?? 0),
                (int) $sold->get($key, 0),
                (int) ($return->returns ?? 0),
                (int) ($return->returned ?? 0),
                $in[$key]['cambio'] ?? 0,
                -($out[$key]['cambio'] ?? 0),
                ['contanti' => $in[$key]['contanti'] ?? 0, 'carta' => $in[$key]['carta'] ?? 0],
                ['contanti' => -($out[$key]['contanti'] ?? 0), 'carta' => -($out[$key]['carta'] ?? 0)],
            );
        }

        return $figures;
    }

    /**
     * I centesimi per chiave: contanti, carta e la parte dei cambi che non è denaro.
     *
     * @param  literal-string  $key
     * @return array<array-key, array<string, int>>
     */
    private function payments(Builder $query, string $key): array
    {
        $rows = $query
            ->selectRaw("{$key} as report_key, payments.method, payments.exchanged, sum(payments.amount_cents) as cents")
            ->groupBy('report_key', 'payments.method', 'payments.exchanged')
            ->get();
        $totals = [];

        foreach ($rows as $row) {
            $kind = $row->exchanged ? 'cambio' : PaymentMethod::from($row->method)->value;
            $totals[$row->report_key][$kind] = ($totals[$row->report_key][$kind] ?? 0) + (int) $row->cents;
        }

        return $totals;
    }
}
