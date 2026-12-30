<?php

namespace App\Services;

use App\Exceptions\ServerProblem;
use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Storage;

/**
 * Toglie i dati di prova prima dell'apertura, così la numerazione parte da 1.
 * Dopo averlo fatto scrive `opened_at` nelle impostazioni, e da quel momento
 * si rifiuta sempre: i dati veri non si possono cancellare da qui.
 */
class ShopOpeningService
{
    public const OPENED_AT = 'opened_at';

    /** Restano com'è: sono la configurazione dell'app e del negozio. */
    public const KEPT = [
        'migrations', 'roles', 'users', 'settings', 'size_systems', 'sizes', 'locations', 'registers', 'printers',
    ];

    /** Si possono tenere, se sono già quelli veri. */
    public const CATALOG = [
        'brands', 'categories', 'products', 'variants', 'suppliers', 'product_supplier', 'rating_criteria', 'product_ratings',
    ];

    /** Si svuotano sempre. */
    public const CLEARED = [
        'sales', 'sale_lines', 'payments', 'returns', 'return_lines', 'invoices', 'document_sequences', 'email_logs',
        'register_sessions', 'carts', 'cart_lines',
        'goods_receipts', 'goods_receipt_lines', 'transfers', 'transfer_lines', 'stock_counts', 'stock_count_lines',
        'stock_movements', 'stock_levels', 'print_jobs',
        'promotions', 'promotion_items', 'price_history',
        'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens',
    ];

    public function openedAt(Connection $database): ?string
    {
        $value = $database->table('settings')->where('key', self::OPENED_AT)->value('value');

        return $value === null ? null : (string) $value;
    }

    /**
     * @param  Connection  $root  con i permessi per svuotare le tabelle
     * @param  bool  $keepCatalog  falso per eliminare anche prodotti, categorie, marche, fornitori e voti
     * @param  list<int>  $removedUsers  utenti di prova da eliminare
     */
    public function open(Connection $root, bool $keepCatalog, array $removedUsers): void
    {
        if ($this->openedAt($root) !== null) {
            throw new ServerProblem('Il negozio è già aperto: i suoi dati non si cancellano.');
        }

        $this->checkUsers($root, $keepCatalog, $removedUsers);

        $schema = $root->getSchemaBuilder();
        $schema->disableForeignKeyConstraints();

        try {
            // `truncate` e non `delete`: così anche i codici di vendite e resi ripartono da 1.
            foreach ([...self::CLEARED, ...($keepCatalog ? [] : self::CATALOG)] as $table) {
                $root->table($table)->truncate();
            }
        } finally {
            $schema->enableForeignKeyConstraints();
        }

        $root->table('users')->whereIn('id', $removedUsers)->delete();

        if ($keepCatalog) {
            $this->restartCatalog($root);
        } else {
            Storage::disk('local')->deleteDirectory(BackupService::PHOTOS);
        }

        $root->table('settings')->insert([
            'key' => self::OPENED_AT, 'value' => now()->toIso8601String(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Senza carichi non c'è un costo medio, e lo storico dei prezzi riparte da
     * quelli di adesso: i prezzi di prova falserebbero il minimo a 30 giorni.
     */
    private function restartCatalog(Connection $root): void
    {
        $now = now();
        $root->table('variants')->update(['avg_cost' => 0]);

        $columns = ['product_id', 'variant_id', 'price_cents', 'kind', 'valid_from', 'created_at', 'updated_at'];
        $root->table('price_history')->insertUsing($columns, $root->table('products')
            ->selectRaw("id, null, base_price_cents, 'listino', ?, ?, ?", [$now, $now, $now])->orderBy('id'));
        $root->table('price_history')->insertUsing($columns, $root->table('variants')
            ->selectRaw("product_id, id, price_cents, 'listino', ?, ?, ?", [$now, $now, $now])->whereNotNull('price_cents')->orderBy('id'));
    }

    /**
     * @param  list<int>  $removed
     */
    private function checkUsers(Connection $root, bool $keepCatalog, array $removed): void
    {
        $admins = User::on($root->getName())->whereNotIn('id', $removed)->where('active', true)->with('role')->get()
            ->filter(fn (User $user) => $user->role->isAdmin());

        if ($admins->isEmpty()) {
            throw new ServerProblem('Deve restare almeno un amministratore attivo.');
        }

        if ($keepCatalog && $root->table('product_ratings')->whereIn('user_id', $removed)->exists()) {
            throw new ServerProblem('Uno degli utenti da eliminare ha dato dei voti ai prodotti: tienilo e disattivalo, oppure togli i suoi voti.');
        }
    }
}
