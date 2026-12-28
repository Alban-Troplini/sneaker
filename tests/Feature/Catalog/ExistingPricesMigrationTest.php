<?php

namespace Tests\Feature\Catalog;

use App\Models\PriceHistory;
use App\Models\Product;
use App\Models\Variant;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Parte dal database della tappa 3, con prodotti già creati.
 */
class ExistingPricesMigrationTest extends TestCase
{
    use DatabaseMigrations;

    public function test_history_starts_with_the_prices_already_in_use()
    {
        $this->travelTo('2026-12-01 10:00:00');
        $product = Product::factory()->create(['base_price_cents' => 12990]);
        Variant::factory()->for($product)->create(['color' => 'Nero']);
        $priced = Variant::factory()->for($product)->create(['color' => 'Oro', 'price_cents' => 15000]);

        // Tutte le migrazioni dalla tappa 4 in poi, comprese quelle delle tappe future.
        $steps = DB::table('migrations')->where('migration', '>=', '2026_12_28_220000')->count();
        $this->travelTo('2026-12-20 10:00:00');
        $this->artisan('migrate:rollback', ['--step' => $steps])->assertSuccessful();
        $this->artisan('migrate')->assertSuccessful();

        $rows = PriceHistory::query()->orderBy('id')->get();

        $this->assertSame([[null, 12990], [$priced->id, 15000]], $rows->map(
            fn (PriceHistory $row) => [$row->variant_id, $row->price_cents],
        )->all());

        foreach ($rows as $row) {
            $this->assertSame($product->id, $row->product_id);
            $this->assertSame('2026-12-01 10:00:00', $row->valid_from->toDateTimeString());
            $this->assertNull($row->valid_to);
            $this->assertNull($row->user_id);
        }
    }
}
