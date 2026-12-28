<?php

namespace Tests\Feature\Stock;

use App\Enums\LocationType;
use App\Enums\MovementReason;
use App\Models\Location;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Variant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use RuntimeException;
use Tests\Concerns\ChecksStock;
use Tests\TestCase;

class TransferTest extends TestCase
{
    use ChecksStock, RefreshDatabase;

    private User $seller;

    private Variant $black;

    private Variant $white;

    private Location $shop;

    private Location $warehouse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seller = User::factory()->create();
        $this->actingAs($this->seller);
        $product = Product::factory()->create(['name' => 'Air Max']);
        $this->black = Variant::factory()->for($product)->create(['color' => 'Nero']);
        $this->white = Variant::factory()->for($product)->create(['color' => 'Bianco']);
        $this->shop = Location::ofType(LocationType::Shop);
        $this->warehouse = Location::ofType(LocationType::Warehouse);
        $this->addStock($this->black, $this->warehouse, 5);
    }

    /**
     * @param  array<int, int|string|null>  $quantities  pezzi per id della variante
     * @param  array<string, mixed>  $changes
     */
    private function transfer(array $quantities, array $changes = []): TestResponse
    {
        return $this->from(route('transfers.create'))->post(route('transfers.store'), [
            'from_location_id' => $this->warehouse->id,
            'to_location_id' => $this->shop->id,
            'quantities' => array_map(
                fn (int $id, int|string|null $qty) => ['variant_id' => $id, 'qty' => $qty],
                array_keys($quantities),
                $quantities,
            ),
            ...$changes,
        ]);
    }

    public function test_a_seller_transfer_creates_an_exit_and_an_entry_and_keeps_the_average_cost()
    {
        $this->black->forceFill(['avg_cost' => '44.0000'])->save();

        $response = $this->transfer([$this->black->id => '2', $this->white->id => '']);

        $transfer = Transfer::query()->sole();
        $response->assertSessionHasNoErrors()->assertRedirect(route('transfers.show', $transfer));
        $this->assertSame($this->seller->id, $transfer->user_id);
        $this->assertSame(3, $this->stock($this->black, $this->warehouse));
        $this->assertSame(2, $this->stock($this->black, $this->shop));
        $this->assertSame('44.0000', $this->black->refresh()->avg_cost);

        $movements = StockMovement::query()->where('reason', MovementReason::Transfer)->orderBy('id')->get();
        $this->assertSame(
            [[$this->warehouse->id, -2], [$this->shop->id, 2]],
            $movements->map(fn ($movement) => [$movement->location_id, $movement->qty])->all(),
        );
        foreach ($movements as $movement) {
            $this->assertSame($this->seller->id, $movement->user_id);
            $this->assertTrue($movement->source->is($transfer));
        }
        $this->assertStockMatchesMovements();
    }

    public function test_more_pieces_than_expected_need_a_second_yes()
    {
        $this->transfer([$this->black->id => 7])
            ->assertRedirect(route('transfers.create'))
            ->assertSessionHasErrors('shortage');
        $message = session('errors')->first('shortage');
        $this->assertStringContainsString('Air Max Nero', $message);
        $this->assertStringContainsString('in Magazzino ne risultano 5, ne escono 7', $message);
        $this->assertDatabaseCount('transfers', 0);
        $this->assertSame(5, $this->stock($this->black, $this->warehouse));

        $this->transfer([$this->black->id => 7], ['accept_shortage' => true])->assertSessionHasNoErrors();

        $this->assertSame(-2, $this->stock($this->black, $this->warehouse));
        $this->assertSame(7, $this->stock($this->black, $this->shop));
        $this->assertStockMatchesMovements();
    }

    public function test_the_same_variant_written_twice_is_added_up()
    {
        $this->transfer([], ['quantities' => [
            ['variant_id' => $this->black->id, 'qty' => 3],
            ['variant_id' => $this->black->id, 'qty' => 3],
        ]])->assertSessionHasErrors('shortage');
    }

    public function test_an_error_halfway_leaves_everything_as_it_was()
    {
        // Fallisce sull'entrata, quando l'uscita è già scritta.
        StockMovement::created(function (StockMovement $movement): void {
            if ($movement->location_id === $this->shop->id) {
                throw new RuntimeException('guasto');
            }
        });

        $this->transfer([$this->black->id => 1])->assertServerError();

        $this->assertDatabaseCount('transfers', 0);
        $this->assertDatabaseCount('transfer_lines', 0);
        $this->assertSame(5, $this->stock($this->black, $this->warehouse));
        $this->assertStockMatchesMovements();
    }

    public function test_wrong_values_are_refused()
    {
        $this->transfer([$this->black->id => 1], ['to_location_id' => $this->warehouse->id])->assertSessionHasErrors('to_location_id');
        $this->transfer([$this->black->id => 1], ['from_location_id' => ''])->assertSessionHasErrors('from_location_id');
        $this->transfer([$this->black->id => 1], ['to_location_id' => 99])->assertSessionHasErrors('to_location_id');
        $this->transfer([])->assertSessionHasErrors('quantities');
        $this->transfer([$this->black->id => 0])->assertSessionHasErrors(['quantities' => 'Scrivi quanti pezzi vuoi trasferire.']);
        $this->transfer([$this->black->id => -1])->assertSessionHasErrors('quantities.0.qty');
        $this->transfer([$this->black->id => '1,5'])->assertSessionHasErrors('quantities.0.qty');
        $this->transfer([99999 => 1])->assertSessionHasErrors('quantities.0.variant_id');
        $this->transfer([], ['quantities' => 'x'])->assertSessionHasErrors('quantities');

        $this->assertDatabaseCount('transfers', 0);
    }

    public function test_pages_show_transfers_to_the_seller_without_costs()
    {
        $this->black->forceFill(['avg_cost' => '43.2100'])->save();
        $this->transfer([$this->black->id => 2]);
        $transfer = Transfer::query()->sole();

        $this->get(route('transfers.index'))->assertInertia(fn (Assert $page) => $page
            ->component('transfers/index')
            ->where('transfers.0.from', 'Magazzino')
            ->where('transfers.0.to', 'Negozio')
            ->where('transfers.0.pieces', 2),
        );
        $this->get(route('transfers.create'))->assertInertia(fn (Assert $page) => $page
            ->component('transfers/form')
            ->has('locations', 3),
        );
        $this->get(route('transfers.show', $transfer))
            ->assertInertia(fn (Assert $page) => $page
                ->component('transfers/show')
                ->where('rows.0.name', 'Air Max')
                ->where('rows.0.qty', 2))
            ->assertDontSee('43.21')
            ->assertDontSee('avg_cost');
    }

    public function test_a_transfer_cannot_be_changed()
    {
        $this->transfer([$this->black->id => 2]);

        $this->expectException(LogicException::class);
        Transfer::query()->sole()->forceFill(['to_location_id' => $this->warehouse->id])->save();
    }
}
