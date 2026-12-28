<?php

namespace Tests\Concerns;

use App\Models\Location;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Variant;
use App\Services\AdjustmentService;

/**
 * Giacenze nei test: come si creano, come si leggono e la regola che vale sempre.
 */
trait ChecksStock
{
    protected function addStock(Variant $variant, Location $location, int $qty): void
    {
        app(AdjustmentService::class)->adjust($location, [$variant->id => $qty], 'Pezzi di prova', User::factory()->admin()->create(), true);
    }

    protected function stock(Variant $variant, Location $location): int
    {
        return (int) StockLevel::query()
            ->where(['variant_id' => $variant->id, 'location_id' => $location->id])
            ->value('qty');
    }

    /** Ogni giacenza è la somma dei suoi movimenti, e non ce ne sono altre. */
    protected function assertStockMatchesMovements(): void
    {
        $sums = StockMovement::query()
            ->selectRaw('variant_id, location_id, sum(qty) as total')
            ->groupBy('variant_id', 'location_id')
            ->get();

        $this->assertSame(StockLevel::query()->count(), $sums->count());

        foreach ($sums as $sum) {
            $this->assertDatabaseHas('stock_levels', [
                'variant_id' => $sum->variant_id,
                'location_id' => $sum->location_id,
                'qty' => (int) $sum->getAttribute('total'),
            ]);
        }
    }
}
