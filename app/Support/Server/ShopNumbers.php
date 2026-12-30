<?php

namespace App\Support\Server;

use Illuminate\Database\Connection;

/**
 * I numeri che contano del negozio, per dire se due database sono uguali, e i
 * controlli che un database sano supera sempre. Legge qualunque connessione,
 * anche quella di un backup appena ripristinato.
 */
class ShopNumbers
{
    public function __construct(private Connection $database) {}

    /**
     * Letti in un solo istante, senza bloccare chi vende.
     *
     * @return array<string, string>
     */
    public function all(): array
    {
        return $this->database->transaction(fn () => [
            'Vendite' => $this->count('sales').', '.$this->euro('sales', 'total_cents'),
            'Pezzi venduti' => $this->sum('sale_lines', 'qty'),
            'Pagamenti' => $this->count('payments').', '.$this->euro('payments', 'amount_cents'),
            'Resi' => $this->count('returns').', '.$this->euro('returns', 'total_cents'),
            'Aperture di cassa' => $this->count('register_sessions'),
            'Contanti contati alle chiusure' => $this->euro('register_sessions', 'counted_cents'),
            ...$this->numbering(),
            'Email di fatture' => $this->count('email_logs'),
            'Pezzi in giacenza' => $this->sum('stock_levels', 'qty'),
            'Movimenti di merce' => $this->count('stock_movements'),
            'Carichi' => $this->count('goods_receipts'),
            'Prodotti' => $this->count('products'),
            'Taglie e colori' => $this->count('variants'),
            'Prodotti con foto' => (string) $this->database->table('products')->whereNotNull('image_path')->count(),
            'Promozioni' => $this->count('promotions'),
            'Fornitori' => $this->count('suppliers'),
            'Utenti' => $this->count('users'),
        ]);
    }

    /**
     * Cosa non torna dentro questo database. Vuoto se è tutto a posto.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        return $this->database->transaction(fn () => array_values(array_filter([
            $this->problem('giacenze diverse dalla somma dei movimenti', '
                select count(*) from (
                    select variant_id, location_id, sum(qty) as pieces from (
                        select variant_id, location_id, qty from stock_levels
                        union all
                        select variant_id, location_id, -qty from stock_movements
                    ) as rows_ group by variant_id, location_id having sum(qty) <> 0
                ) as wrong'),
            $this->problem('vendite con pagamenti diversi dal totale', '
                select count(*) from sales where total_cents <> (
                    select coalesce(sum(amount_cents), 0) from payments where payments.sale_id = sales.id
                )'),
            $this->problem('resi con rimborsi diversi dal totale', '
                select count(*) from `returns` where -cast(total_cents as signed) <> (
                    select coalesce(sum(amount_cents), 0) from payments where payments.return_id = `returns`.id
                )'),
            $this->problem('numerazioni di fatture con salti o diverse dal contatore', '
                select count(*) from (
                    select i.type, i.year from invoices i
                    left join document_sequences s on s.type = i.type and s.year = i.year
                    group by i.type, i.year, s.last_number
                    having count(*) <> max(i.number) or s.last_number is null or s.last_number <> max(i.number)
                ) as wrong'),
        ])));
    }

    /**
     * Le foto che i prodotti si aspettano di trovare, come percorsi dentro `storage/app/private`.
     *
     * @return list<string>
     */
    public function photos(): array
    {
        return array_values($this->database->table('products')->whereNotNull('image_path')->orderBy('id')
            ->pluck('image_path')->map(strval(...))->all());
    }

    /**
     * L'impronta di ogni tabella: cambia se cambia anche una sola cella. Su
     * MySQL ferma le scritture per un attimo, quindi va usata a casse ferme.
     *
     * @param  list<string>  $except
     * @return array<string, string>
     */
    public function fingerprints(array $except = []): array
    {
        $tables = array_diff(array_map(strval(...), array_column($this->database->getSchemaBuilder()->getTables($this->database->getDatabaseName()), 'name')), $except);
        sort($tables);
        $prints = [];

        foreach ($tables as $table) {
            $row = (array) $this->database->selectOne("checksum table `{$table}` extended");
            $prints[$table] = (string) ($row['Checksum'] ?? '');
        }

        return $prints;
    }

    /** @return array<string, string> */
    private function numbering(): array
    {
        $rows = $this->database->table('invoices')
            ->selectRaw('type, year, count(*) as documents, max(number) as last_number')
            ->groupBy('type', 'year')->orderBy('year')->orderBy('type')->get();
        $numbers = [];

        foreach ($rows as $row) {
            $name = $row->type === 'fattura' ? 'Fatture' : 'Note di credito';
            $numbers["{$name} {$row->year}"] = "{$row->documents}, ultimo numero {$row->last_number}";
        }

        return $numbers === [] ? ['Fatture' => '0'] : $numbers;
    }

    private function count(string $table): string
    {
        return (string) $this->database->table($table)->count();
    }

    private function sum(string $table, string $column): string
    {
        return (string) (int) $this->database->table($table)->sum($column);
    }

    private function euro(string $table, string $column): string
    {
        return number_format((int) $this->database->table($table)->sum($column) / 100, 2, ',', '.').' €';
    }

    private function problem(string $name, string $query): ?string
    {
        $wrong = (int) $this->database->scalar($query);

        return $wrong === 0 ? null : "{$name}: {$wrong}";
    }
}
