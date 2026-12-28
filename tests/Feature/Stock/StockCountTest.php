<?php

namespace Tests\Feature\Stock;

use App\Enums\LocationType;
use App\Enums\MovementReason;
use App\Exceptions\StockCountAlreadyConfirmed;
use App\Models\GoodsReceipt;
use App\Models\Location;
use App\Models\Product;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Variant;
use App\Services\GoodsReceiptService;
use App\Services\StockCountService;
use App\Services\TransferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\Concerns\ChecksStock;
use Tests\TestCase;

class StockCountTest extends TestCase
{
    use ChecksStock, RefreshDatabase;

    private User $admin;

    private Variant $black;

    private Variant $white;

    private Location $shop;

    private Location $warehouse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
        $product = Product::factory()->create(['name' => 'Air Max']);
        $this->black = Variant::factory()->for($product)->create(['color' => 'Nero']);
        $this->white = Variant::factory()->for($product)->create(['color' => 'Bianco']);
        $this->shop = Location::ofType(LocationType::Shop);
        $this->warehouse = Location::ofType(LocationType::Warehouse);
    }

    private function open(?Location $location = null): StockCount
    {
        $this->post(route('stock-counts.store'), ['location_id' => ($location ?? $this->shop)->id])->assertSessionHasNoErrors();

        return StockCount::query()->latest('id')->firstOrFail();
    }

    /**
     * @param  array<int, int|string|null>  $counted  pezzi per id della variante
     */
    private function enter(StockCount $count, array $counted): TestResponse
    {
        return $this->put(route('stock-counts.update', $count), ['quantities' => array_map(
            fn (int $id, int|string|null $qty) => ['variant_id' => $id, 'qty' => $qty],
            array_keys($counted),
            $counted,
        )]);
    }

    private function confirm(StockCount $count): TestResponse
    {
        return $this->post(route('stock-counts.confirm', $count));
    }

    private function transfer(int $qty): void
    {
        app(TransferService::class)->transfer($this->shop, $this->warehouse, [$this->black->id => $qty], $this->admin);
    }

    /** Il criterio di fine della tappa 7. */
    public function test_stock_is_the_sum_of_movements_after_receipts_transfers_adjustments_and_a_count()
    {
        $receipt = app(GoodsReceiptService::class)->saveDraft(null, [
            'supplier_id' => Supplier::factory()->create()->id,
            'location_id' => $this->warehouse->id,
            'received_at' => today(),
        ], [
            ['variant_id' => $this->black->id, 'qty' => 10, 'unit_cost_cents' => 4000],
            ['variant_id' => $this->white->id, 'qty' => 6, 'unit_cost_cents' => 4000],
        ], $this->admin);
        $this->assertInstanceOf(GoodsReceipt::class, $receipt);
        $this->post(route('receipts.confirm', $receipt));
        $this->assertStockMatchesMovements();

        $this->post(route('transfers.store'), [
            'from_location_id' => $this->warehouse->id,
            'to_location_id' => $this->shop->id,
            'quantities' => [['variant_id' => $this->black->id, 'qty' => 4], ['variant_id' => $this->white->id, 'qty' => 2]],
        ])->assertSessionHasNoErrors();
        $this->assertStockMatchesMovements();

        $this->post(route('adjustments.store'), [
            'location_id' => $this->warehouse->id,
            'direction' => 'togli',
            'motive' => 'Pezzo rovinato',
            'quantities' => [['variant_id' => $this->white->id, 'qty' => 1]],
        ])->assertSessionHasNoErrors();
        $this->assertStockMatchesMovements();

        $count = $this->open();
        $this->enter($count, [$this->black->id => 3, $this->white->id => 3]);
        $this->confirm($count);

        $this->assertStockMatchesMovements();
        $this->assertSame([3, 3], [$this->stock($this->black, $this->shop), $this->stock($this->white, $this->shop)]);
        $this->assertSame([6, 3], [$this->stock($this->black, $this->warehouse), $this->stock($this->white, $this->warehouse)]);
        $this->assertSame('40.0000', $this->black->refresh()->avg_cost);
    }

    public function test_the_difference_stays_right_when_goods_move_after_the_count()
    {
        $this->addStock($this->black, $this->shop, 5);
        $count = $this->open();

        // Ne risultano 5 e ne conto 4: manca un pezzo. Poi 2 vanno in magazzino.
        $this->enter($count, [$this->black->id => 4])->assertSessionHasNoErrors();
        $this->transfer(2);

        $this->get(route('stock-counts.show', $count))->assertInertia(fn (Assert $page) => $page
            ->component('stock-counts/show')
            ->where('lines.0.expected', 5)
            ->where('lines.0.counted', 4)
            ->where('lines.0.current', 3),
        );
        $this->confirm($count);

        $this->assertSame(2, $this->stock($this->black, $this->shop));
        $this->assertStockMatchesMovements();
    }

    public function test_goods_moved_before_the_count_are_already_in_the_expected_pieces()
    {
        $this->addStock($this->black, $this->shop, 5);
        $count = $this->open();
        $this->transfer(2);
        $this->enter($count, [$this->black->id => 3]);
        $this->confirm($count);

        $this->assertSame(3, $this->stock($this->black, $this->shop));
        $this->assertDatabaseMissing('stock_movements', ['source_type' => 'stock_count']);
    }

    public function test_counting_again_starts_from_the_stock_of_that_moment()
    {
        $this->addStock($this->black, $this->shop, 5);
        $count = $this->open();
        $this->enter($count, [$this->black->id => 4]);
        $this->transfer(1);
        // Riconto: ora sullo scaffale ce ne sono 4, quanti ne risultano.
        $this->enter($count, [$this->black->id => 4]);

        $line = $count->lines()->sole();
        $this->assertSame([4, 4], [$line->expected_qty, $line->counted_qty]);

        $this->confirm($count);
        $this->assertSame(4, $this->stock($this->black, $this->shop));
    }

    public function test_confirming_creates_one_adjustment_for_each_difference()
    {
        $this->addStock($this->black, $this->shop, 2);
        $this->addStock($this->white, $this->shop, 1);
        $count = $this->open();
        $this->enter($count, [$this->black->id => 2, $this->white->id => 3]);
        $this->assertDatabaseCount('stock_movements', 2);

        $this->confirm($count)->assertRedirect(route('stock-counts.show', $count));

        $movement = StockMovement::query()->where('source_type', 'stock_count')->sole();
        $this->assertSame($this->white->id, $movement->variant_id);
        $this->assertSame(2, $movement->qty);
        $this->assertSame(MovementReason::Adjustment, $movement->reason);
        $this->assertSame('Inventario del '.now()->format('d/m/Y'), $movement->note);
        $this->assertSame($this->admin->id, $movement->user_id);
        $this->assertTrue($movement->source->is($count));
        $this->assertNotNull($count->refresh()->closed_at);
    }

    public function test_a_confirmed_count_cannot_be_changed_or_confirmed_again()
    {
        $this->addStock($this->black, $this->shop, 2);
        $count = $this->open();
        $this->enter($count, [$this->black->id => 1]);
        $stale = StockCount::query()->findOrFail($count->id);
        $this->confirm($count);
        $before = $count->refresh()->getAttributes();

        foreach ([
            $this->confirm($count),
            $this->enter($count, [$this->black->id => 9]),
            $this->post(route('stock-counts.zero', $count)),
            $this->delete(route('stock-counts.destroy', $count)),
        ] as $response) {
            $response->assertRedirect(route('stock-counts.show', $count))->assertInertiaFlash('toast.type', 'error');
        }

        $this->assertSame($before, $count->refresh()->getAttributes());
        $this->assertSame(1, $count->lines()->sole()->counted_qty);
        $this->assertSame(1, $this->stock($this->black, $this->shop));

        // Nemmeno partendo da una copia letta prima della conferma.
        $this->assertFalse($stale->isConfirmed());
        try {
            app(StockCountService::class)->confirm($stale, $this->admin);
            $this->fail('Confermato due volte.');
        } catch (StockCountAlreadyConfirmed) {
            $this->assertSame(1, $this->stock($this->black, $this->shop));
        }

        $this->expectException(LogicException::class);
        $count->forceFill(['closed_at' => now()->addDay()])->save();
    }

    public function test_what_is_not_counted_stays_as_it_is_or_is_set_to_zero_on_request()
    {
        $this->addStock($this->black, $this->shop, 2);
        $this->addStock($this->white, $this->shop, 3);
        $other = Variant::factory()->create();
        $this->addStock($other, $this->shop, 4);
        $this->addStock($other, $this->warehouse, 9);
        $count = $this->open();
        $this->enter($count, [$this->black->id => 2]);

        $this->get(route('stock-counts.show', $count))->assertInertia(fn (Assert $page) => $page
            ->has('lines', 1)
            ->has('uncounted', 2)
            ->where('uncounted_total', 2)
            ->where('uncounted.0.variant_id', $this->white->id)
            ->where('uncounted.0.expected', 3),
        );

        $this->post(route('stock-counts.zero', $count), ['variant_id' => $this->white->id])->assertSessionHasNoErrors();
        $this->confirm($count);

        $this->assertSame([2, 0, 4], array_map(fn (Variant $variant) => $this->stock($variant, $this->shop), [$this->black, $this->white, $other]));

        $second = $this->open();
        $this->post(route('stock-counts.zero', $second));
        // Quelle già a zero non servono: resta solo ciò che risultava ancora.
        $this->assertEqualsCanonicalizing([$this->black->id, $other->id], $second->lines()->pluck('variant_id')->all());
        $this->confirm($second);

        $this->assertSame(0, $this->stock($other, $this->shop));
        $this->assertSame(9, $this->stock($other, $this->warehouse));
        $this->assertStockMatchesMovements();
    }

    public function test_a_count_is_removed_by_leaving_the_field_empty()
    {
        $count = $this->open();
        $this->enter($count, [$this->black->id => 0, $this->white->id => 1]);
        $this->assertSame(2, $count->lines()->count());

        $this->enter($count, [$this->white->id => '']);

        $this->assertSame($this->black->id, $count->lines()->sole()->variant_id);
        $this->assertSame(0, $count->lines()->sole()->counted_qty);
    }

    public function test_each_location_has_one_open_count_at_a_time()
    {
        $first = $this->open();
        $this->assertTrue($this->open()->is($first));
        $this->assertFalse($this->open($this->warehouse)->is($first));

        $this->enter($first, [$this->black->id => 1]);
        $this->confirm($first);
        $this->assertFalse($this->open()->is($first));
    }

    public function test_an_empty_count_is_not_confirmed_but_can_be_deleted()
    {
        $this->post(route('stock-counts.store'), [])->assertSessionHasErrors('location_id');
        $count = $this->open();

        $this->confirm($count)->assertInertiaFlash('toast.type', 'error');
        $this->assertFalse($count->refresh()->isConfirmed());
        $this->enter($count, [])->assertSessionHasErrors('quantities');
        $this->enter($count, [$this->black->id => -1])->assertSessionHasErrors('quantities.0.qty');

        $this->enter($count, [$this->black->id => 1]);
        $this->delete(route('stock-counts.destroy', $count))->assertRedirect(route('stock-counts.index'));
        $this->assertSame(0, StockCount::query()->count() + StockCountLine::query()->count() + StockMovement::query()->count());
    }

    public function test_the_list_keeps_open_counts_first()
    {
        $closed = $this->open();
        $this->enter($closed, [$this->black->id => 1]);
        $open = $this->open($this->warehouse);
        $this->confirm($closed);
        $newer = $this->open();
        $this->enter($newer, [$this->black->id => 1]);
        $this->confirm($newer);

        $this->get(route('stock-counts.index'))->assertInertia(fn (Assert $page) => $page
            ->component('stock-counts/index')
            ->where('counts.0.id', $open->id)
            ->where('counts.1.id', $newer->id)
            ->where('counts.1.counted', 1)
            ->where('counts.2.id', $closed->id),
        );
    }

    public function test_seller_cannot_see_or_use_counts()
    {
        $count = $this->open();
        $this->actingAs(User::factory()->create());

        $this->get(route('stock-counts.index'))->assertForbidden();
        $this->get(route('stock-counts.show', $count))->assertForbidden();
        $this->post(route('stock-counts.store'), ['location_id' => $this->shop->id])->assertForbidden();
        $this->enter($count, [$this->black->id => 1])->assertForbidden();
        $this->post(route('stock-counts.zero', $count))->assertForbidden();
        $this->confirm($count)->assertForbidden();
        $this->delete(route('stock-counts.destroy', $count))->assertForbidden();
        $this->assertFalse($count->refresh()->isConfirmed());
    }
}
