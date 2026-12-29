<?php

namespace App\Services;

use App\Models\GoodsReceipt;
use App\Models\ProductSupplier;
use App\Models\Variant;

/**
 * Unico punto che scrive il costo medio. Tutti i costi sono IVA esclusa.
 */
class CostService
{
    /** Il costo medio è in euro con quattro decimali: 1 centesimo = 100 unità. */
    private const UNITS_PER_CENT = 100;

    /**
     * Costo medio ponderato dopo l'arrivo di nuova merce, in euro: "10.6667".
     * Lavora con numeri interi, quindi arrotonda una volta sola, alla fine.
     *
     * @param  int  $stock  pezzi presenti prima dell'arrivo
     * @param  string  $average  costo medio prima dell'arrivo
     */
    public static function average(int $stock, string $average, int $qty, int $unitCostCents): string
    {
        return self::weigh($stock, $average, $qty, $unitCostCents * self::UNITS_PER_CENT);
    }

    /**
     * Va chiamato prima di registrare il movimento, con la variante già
     * bloccata da `StockService::lock`.
     *
     * @param  int  $stock  pezzi presenti prima dell'arrivo, in tutte le sedi
     */
    public function receive(int $variantId, int $stock, int $qty, int $unitCostCents): void
    {
        $variant = Variant::query()->lockForUpdate()->findOrFail($variantId);

        $variant->forceFill([
            'avg_cost' => self::average($stock, $variant->avg_cost, $qty, $unitCostCents),
        ])->save();
    }

    /**
     * La merce di un reso rientra al costo con cui era uscita, come un carico a
     * quel costo: così costo del venduto più valore del magazzino resta uguale a
     * quanto si è speso. Con il costo di adesso il margine del reso e quello
     * della vendita successiva non tornerebbero.
     *
     * Un costo zero vuol dire che alla vendita non si conosceva: non dice niente
     * e il costo medio resta com'è. Va chiamato come `receive`.
     *
     * @param  int  $stock  pezzi presenti prima del reso, in tutte le sedi
     * @param  string  $unitCost  il costo salvato nella riga di vendita
     */
    public function takeBack(int $variantId, int $stock, int $qty, string $unitCost): void
    {
        $cost = self::toUnits($unitCost);

        if ($cost === 0) {
            return;
        }

        $variant = Variant::query()->lockForUpdate()->findOrFail($variantId);
        $variant->forceFill(['avg_cost' => self::weigh($stock, $variant->avg_cost, $qty, $cost)])->save();
    }

    /**
     * Aggiorna l'ultimo costo del fornitore per ogni prodotto del carico e, se
     * manca, crea il collegamento. Codice, consegna e quantità minima restano.
     * Se un prodotto ha più costi vale l'ultima riga.
     */
    public function updateSupplierCosts(GoodsReceipt $receipt): void
    {
        $rows = [];

        foreach ($receipt->lines->sortBy('id') as $line) {
            $rows[$line->variant->product_id] = [
                'product_id' => $line->variant->product_id,
                'supplier_id' => $receipt->supplier_id,
                'last_cost_cents' => $line->unit_cost_cents,
            ];
        }

        ksort($rows);

        ProductSupplier::query()->upsert(array_values($rows), ['product_id', 'supplier_id'], ['last_cost_cents']);
    }

    private static function weigh(int $stock, string $average, int $qty, int $cost): string
    {
        if ($stock <= 0) {
            return self::toEuro($cost);
        }

        $pieces = $stock + $qty;
        $value = $stock * self::toUnits($average) + $qty * $cost;

        return self::toEuro(intdiv(2 * $value + $pieces, 2 * $pieces));
    }

    private static function toUnits(string $euro): int
    {
        [$whole, $decimals] = [...explode('.', $euro), ''];

        return (int) $whole * 10_000 + (int) str_pad($decimals, 4, '0');
    }

    private static function toEuro(int $units): string
    {
        return sprintf('%d.%04d', intdiv($units, 10_000), $units % 10_000);
    }
}
