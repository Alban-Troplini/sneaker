<?php

namespace App\Support;

use App\Enums\CartStatus;
use App\Enums\LocationType;
use App\Models\Cart;
use App\Models\CartLine;
use App\Models\Location;
use App\Models\Register;
use App\Models\StockLevel;
use App\Models\Variant;
use App\Services\CartService;
use App\Services\PricingService;
use App\Services\RegisterSessionService;

/**
 * Una cassa: l'apertura, il carrello e quelli in sospeso, con prezzi e totali di adesso.
 * Lo vedono i venditori: niente costi e fornitori.
 */
class CartOverview
{
    private const RELATIONS = ['lines.variant.product.brand', 'lines.variant.size'];

    public function __construct(
        private CartService $carts,
        private PricingService $pricing,
        private RegisterSessionService $sessions,
    ) {}

    /**
     * @return array{session: array<string, mixed>|null, cart: array<string, mixed>|null, suspended: list<array<string, mixed>>}
     */
    public function state(Register $register): array
    {
        return [
            'session' => $this->session($register),
            'cart' => $this->cart($register),
            'suspended' => array_values(Cart::query()
                ->where('status', CartStatus::Suspended)
                ->with(['user', 'register', ...self::RELATIONS])
                ->orderByDesc('suspended_at')
                ->orderByDesc('id')
                ->get()
                ->map(fn (Cart $cart) => [
                    'id' => $cart->id,
                    'suspended_at' => $cart->suspended_at?->toIso8601String(),
                    'user' => $cart->user->name,
                    'register' => $cart->register->name,
                    ...$this->totals($cart),
                ])
                ->all()),
        ];
    }

    /**
     * L'apertura in corso, null se la cassa è chiusa.
     *
     * @return array<string, mixed>|null
     */
    private function session(Register $register): ?array
    {
        $session = $this->sessions->current($register);

        return $session === null ? null : [
            'id' => $session->id,
            'opened_at' => $session->opened_at->toIso8601String(),
            'user' => $session->opener->name,
            'opening_cents' => $session->opening_cents,
            'expected_cents' => $this->sessions->expectedCents($session),
            // Rimborsi in contanti, come numero positivo.
            'refunds_cents' => SessionTotals::of([$session->id])[$session->id]['refunds']['contanti'],
            // Aperta un altro giorno: probabilmente nessuno l'ha chiusa.
            'old' => ! $session->opened_at->isToday(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function cart(Register $register): ?array
    {
        $cart = $this->carts->activeCart($register)?->load(self::RELATIONS);

        if ($cart === null) {
            return null;
        }

        $inShop = StockLevel::query()
            ->where('location_id', Location::ofType(LocationType::Shop)->id)
            ->whereIn('variant_id', $cart->lines->pluck('variant_id'))
            ->pluck('qty', 'variant_id');
        $before = $this->pricesAtSuspension($cart);

        return [
            'id' => $cart->id,
            // L'ultimo articolo aggiunto sta in cima.
            'lines' => $cart->lines->sortByDesc('id')->values()->map(function (CartLine $line) use ($inShop, $before): array {
                $variant = $line->variant;
                $price = $this->pricing->priceCents($variant);
                $old = $before[$variant->id] ?? $price;

                return [
                    'variant_id' => $variant->id,
                    ...$variant->label(),
                    'qty' => $line->qty,
                    'price_cents' => $price,
                    'total_cents' => $price * $line->qty,
                    // Solo se è cambiato dopo la sospensione.
                    'old_price_cents' => $old === $price ? null : $old,
                    'in_shop' => (int) $inShop->get($variant->id, 0),
                    'active' => $variant->active && $variant->product->active,
                ];
            }),
            ...$this->totals($cart),
        ];
    }

    /**
     * I prezzi che valevano alla sospensione, per gli articoli che c'erano già.
     *
     * @return array<int, int> centesimi per id della variante
     */
    private function pricesAtSuspension(Cart $cart): array
    {
        if ($cart->suspended_at === null) {
            return [];
        }

        $variants = $cart->lines
            ->filter(fn (CartLine $line) => $line->created_at <= $cart->suspended_at)
            ->map(fn (CartLine $line): Variant => $line->variant);

        return $this->pricing->pricesAt($variants->values()->all(), $cart->suspended_at);
    }

    /**
     * @return array{pieces: int, total_cents: int}
     */
    private function totals(Cart $cart): array
    {
        return [
            'pieces' => (int) $cart->lines->sum('qty'),
            'total_cents' => (int) $cart->lines->sum(
                fn (CartLine $line) => $this->pricing->priceCents($line->variant) * $line->qty,
            ),
        ];
    }
}
