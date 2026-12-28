<?php

namespace App\Services;

use App\Enums\PriceKind;
use App\Models\PriceHistory;
use App\Models\Product;
use App\Models\User;
use App\Models\Variant;
use Illuminate\Support\Facades\DB;

/**
 * Unico punto che legge il prezzo valido e che scrive prezzi e storico.
 */
class PricingService
{
    /**
     * Il prezzo della variante, se c'è, prevale su quello del modello.
     */
    public function priceCents(Variant $variant): int
    {
        return $variant->price_cents ?? $variant->product->base_price_cents;
    }

    /**
     * Vale anche per un prodotto nuovo, che viene salvato qui con il suo primo prezzo.
     */
    public function setBasePrice(Product $product, int $cents, User $user): void
    {
        DB::transaction(function () use ($product, $cents, $user): void {
            if ($product->exists) {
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

            $this->record($product->id, null, $cents, $user);
        });
    }

    /**
     * Senza importo la variante torna al prezzo del modello.
     */
    public function setVariantPrice(Variant $variant, ?int $cents, User $user): void
    {
        DB::transaction(function () use ($variant, $cents, $user): void {
            $current = Variant::query()->lockForUpdate()->findOrFail($variant->id);

            if ($current->price_cents === $cents) {
                return;
            }

            $current->forceFill(['price_cents' => $cents])->save();
            $variant->refresh();

            $this->record($current->product_id, $current->id, $cents, $user);
        });
    }

    /**
     * Chiude il prezzo in vigore e, se ce n'è uno nuovo, lo apre nello stesso istante.
     */
    private function record(int $productId, ?int $variantId, ?int $cents, User $user): void
    {
        $now = now();

        PriceHistory::query()
            ->where('product_id', $productId)
            ->where('variant_id', $variantId)
            ->where('kind', PriceKind::List)
            ->whereNull('valid_to')
            ->update(['valid_to' => $now]);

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
}
