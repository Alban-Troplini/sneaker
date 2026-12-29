<?php

namespace Tests\Concerns;

use App\Enums\PriceKind;
use App\Enums\PromotionType;
use App\Models\Category;
use App\Models\PriceHistory;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\SaleLine;
use App\Models\User;
use App\Models\Variant;
use App\Services\PricingService;
use App\Services\PromotionService;
use App\Support\PromotionDraft;
use Carbon\CarbonImmutable;

/**
 * Promozioni nei test, e la regola che vale sempre sullo storico.
 */
trait MakesPromotions
{
    /**
     * @param  list<Product|Category>  $items
     */
    protected function promote(array $items, int $value, string $from, string $to, string $name = 'Saldi', PromotionType $type = PromotionType::Percent, bool $active = true): Promotion
    {
        return app(PromotionService::class)->create($this->promotionDraft($items, $value, $from, $to, $name, $type, $active), $this->promoter());
    }

    /**
     * @param  list<Product|Category>  $items
     */
    protected function promotionDraft(array $items, int $value, string $from, string $to, string $name = 'Saldi', PromotionType $type = PromotionType::Percent, bool $active = true): PromotionDraft
    {
        return new PromotionDraft(
            $name, $type, $value, CarbonImmutable::parse($from), CarbonImmutable::parse($to), $active,
            array_values(array_map(fn (Product|Category $item) => $item->id, array_filter($items, fn ($item) => $item instanceof Product))),
            array_values(array_map(fn (Product|Category $item) => $item->id, array_filter($items, fn ($item) => $item instanceof Category))),
        );
    }

    protected function promoter(): User
    {
        return User::query()->where('name', 'Promotore')->first() ?? User::factory()->admin()->create(['name' => 'Promotore']);
    }

    protected function priceNow(Variant $variant): int
    {
        return app(PricingService::class)->priceCents($variant->fresh(['product']));
    }

    protected function priceAt(Variant $variant, string $moment): ?int
    {
        return app(PricingService::class)->pricesAt([$variant], CarbonImmutable::parse($moment))[$variant->id] ?? null;
    }

    /**
     * I prezzi in promozione scritti nello storico.
     *
     * @return list<string> per esempio "7992 01/12 10:00:00 → 05/12 10:00:00"
     */
    protected function promotionHistory(Product $product, ?Variant $variant = null): array
    {
        return array_values(PriceHistory::query()
            ->where('product_id', $product->id)
            ->where('variant_id', $variant?->id)
            ->where('kind', PriceKind::Promotion)
            ->orderBy('valid_from')
            ->orderBy('id')
            ->get()
            ->map(fn (PriceHistory $row) => "{$row->price_cents} {$row->valid_from->format('d/m H:i:s')} → {$row->valid_to?->format('d/m H:i:s')}")
            ->all());
    }

    /** Ogni riga di vendita ha il prezzo che lo storico dà per quel momento. */
    protected function assertSalesMatchHistory(): void
    {
        foreach (SaleLine::query()->with('variant')->get() as $line) {
            $soldAt = CarbonImmutable::parse(SaleLine::query()->toBase()->join('sales', 'sales.id', 'sale_lines.sale_id')->where('sale_lines.id', $line->id)->value('sold_at'));
            $this->assertSame($line->unit_price_cents, app(PricingService::class)->pricesAt([$line->variant], $soldAt)[$line->variant_id]);
            $this->assertSame($line->promotion_id !== null, $line->unit_price_cents < $line->list_price_cents);
        }
    }
}
