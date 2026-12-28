<?php

namespace Tests\Feature\Stock;

use App\Enums\LocationType;
use App\Enums\MovementReason;
use App\Enums\ReceiptStatus;
use App\Exceptions\ReceiptAlreadyConfirmed;
use App\Models\GoodsReceipt;
use App\Models\Location;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Variant;
use App\Services\GoodsReceiptService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class GoodsReceiptTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Supplier $supplier;

    private Product $product;

    private Variant $black;

    private Variant $white;

    private Location $shop;

    private Location $warehouse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
        $this->supplier = Supplier::factory()->create(['name' => 'Rossi']);
        $this->product = Product::factory()->create(['name' => 'Air Max']);
        $this->black = Variant::factory()->for($this->product)->create(['color' => 'Nero']);
        $this->white = Variant::factory()->for($this->product)->create(['color' => 'Bianco']);
        $this->shop = Location::ofType(LocationType::Shop);
        $this->warehouse = Location::ofType(LocationType::Warehouse);
    }

    /**
     * @param  array<int, int|string|null>  $quantities  pezzi per id della variante
     * @return array<string, mixed>
     */
    private function item(string $cost, array $quantities): array
    {
        return [
            'unit_cost' => $cost,
            'quantities' => array_map(
                fn (int $id, int|string|null $qty) => ['variant_id' => $id, 'qty' => $qty],
                array_keys($quantities),
                $quantities,
            ),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function data(array $items, array $changes = []): array
    {
        return [
            'supplier_id' => $this->supplier->id,
            'location_id' => $this->warehouse->id,
            'document_no' => 'DDT 12',
            'received_at' => today()->toDateString(),
            'items' => $items,
            ...$changes,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $changes
     */
    private function draft(array $items, array $changes = []): GoodsReceipt
    {
        $this->post(route('receipts.store'), $this->data($items, $changes))->assertSessionHasNoErrors();

        return GoodsReceipt::query()->latest('id')->firstOrFail();
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $changes
     */
    private function receive(array $items, array $changes = []): GoodsReceipt
    {
        $receipt = $this->draft($items, $changes);
        $this->confirm($receipt)->assertRedirect(route('receipts.show', $receipt));

        return $receipt->refresh();
    }

    private function confirm(GoodsReceipt $receipt): TestResponse
    {
        return $this->post(route('receipts.confirm', $receipt));
    }

    private function stock(Variant $variant, Location $location): int
    {
        return (int) StockLevel::query()
            ->where(['variant_id' => $variant->id, 'location_id' => $location->id])
            ->value('qty');
    }

    private function assertStockMatchesMovements(): void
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

    public function test_the_migration_creates_the_three_locations()
    {
        $this->assertSame(
            ['Negozio' => 'negozio', 'Magazzino' => 'magazzino', 'Difettosi' => 'difettosi'],
            DB::table('locations')->orderBy('id')->pluck('type', 'name')->all(),
        );
    }

    /** Il criterio di fine della tappa 6. */
    public function test_two_receipts_at_different_costs_give_the_right_average_cost()
    {
        $this->receive([$this->item('40', [$this->black->id => '10'])]);
        $this->assertSame('40.0000', $this->black->refresh()->avg_cost);

        // In un'altra sede: il costo medio conta tutti i pezzi del negozio e del magazzino.
        $this->receive([$this->item('52,00', [$this->black->id => '5'])], ['location_id' => $this->shop->id]);

        // (10 × 40 + 5 × 52) ÷ 15 = 44
        $this->assertSame('44.0000', $this->black->refresh()->avg_cost);
        $this->assertSame('0.0000', $this->white->refresh()->avg_cost);
        $this->assertSame(10, $this->stock($this->black, $this->warehouse));
        $this->assertSame(5, $this->stock($this->black, $this->shop));
        $this->assertStockMatchesMovements();
    }

    public function test_two_costs_for_the_same_variant_in_one_receipt()
    {
        $receipt = $this->receive([
            $this->item('10', [$this->black->id => 1, $this->white->id => 4]),
            $this->item('11', [$this->black->id => 2]),
        ]);

        $this->assertSame('10.6667', $this->black->refresh()->avg_cost);
        $this->assertSame('10.0000', $this->white->refresh()->avg_cost);
        $this->assertSame(3, $this->stock($this->black, $this->warehouse));
        $this->assertSame(3, $receipt->lines()->count());
        $this->assertStockMatchesMovements();
    }

    public function test_negative_stock_takes_the_cost_of_the_new_receipt()
    {
        $receipt = $this->receive([$this->item('40', [$this->black->id => 1])]);
        DB::transaction(function () use ($receipt): void {
            $stock = app(StockService::class);
            $stock->lock([$this->black->id]);
            $stock->move($this->black->id, $this->shop, -3, MovementReason::Receipt, $receipt, $this->admin);
        });
        $this->assertSame(-3, $this->stock($this->black, $this->shop));

        $this->receive([$this->item('50', [$this->black->id => 6])]);

        $this->assertSame('50.0000', $this->black->refresh()->avg_cost);
        $this->assertStockMatchesMovements();
    }

    public function test_a_draft_moves_nothing_until_it_is_confirmed()
    {
        $receipt = $this->draft([$this->item('39,90', [$this->black->id => '3', $this->white->id => ''])]);

        $this->assertSame(ReceiptStatus::Draft, $receipt->status);
        $this->assertSame($this->admin->id, $receipt->user_id);
        $this->assertSame([[$this->black->id, 3, 3990]], $receipt->lines->map(
            fn ($line) => [$line->variant_id, $line->qty, $line->unit_cost_cents],
        )->all());
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('stock_levels', 0);
        $this->assertDatabaseCount('product_supplier', 0);
        $this->assertSame('0.0000', $this->black->refresh()->avg_cost);

        $this->confirm($receipt);

        $movement = StockMovement::query()->sole();
        $this->assertSame(3, $movement->qty);
        $this->assertSame(MovementReason::Receipt, $movement->reason);
        $this->assertSame($this->warehouse->id, $movement->location_id);
        $this->assertSame($this->admin->id, $movement->user_id);
        $this->assertSame('goods_receipt', $movement->source_type);
        $this->assertTrue($movement->source->is($receipt));
        $this->assertTrue($receipt->refresh()->isConfirmed());
    }

    public function test_a_receipt_is_confirmed_only_once()
    {
        $receipt = $this->receive([$this->item('40', [$this->black->id => 2])]);

        $this->confirm($receipt)
            ->assertRedirect(route('receipts.show', $receipt))
            ->assertInertiaFlash('toast.type', 'error');

        $this->assertSame(2, $this->stock($this->black, $this->warehouse));
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_a_stale_draft_cannot_be_confirmed_again()
    {
        $stale = $this->draft([$this->item('40', [$this->black->id => 2])]);
        $this->confirm($stale);
        $this->assertFalse($stale->isConfirmed());

        $this->expectException(ReceiptAlreadyConfirmed::class);
        app(GoodsReceiptService::class)->confirm($stale, $this->admin);
    }

    public function test_a_confirmed_receipt_cannot_be_changed_or_deleted()
    {
        $receipt = $this->receive([$this->item('40', [$this->black->id => 2])]);
        $before = $receipt->getAttributes();

        $this->get(route('receipts.edit', $receipt))->assertRedirect(route('receipts.show', $receipt));
        $this->put(route('receipts.update', $receipt), $this->data([$this->item('1', [$this->black->id => 99])]))
            ->assertRedirect(route('receipts.show', $receipt))
            ->assertInertiaFlash('toast.type', 'error');
        $this->delete(route('receipts.destroy', $receipt))
            ->assertRedirect(route('receipts.show', $receipt))
            ->assertInertiaFlash('toast.type', 'error');

        $this->assertSame($before, $receipt->refresh()->getAttributes());
        $this->assertDatabaseHas('goods_receipt_lines', ['goods_receipt_id' => $receipt->id, 'qty' => 2, 'unit_cost_cents' => 4000]);

        $this->expectException(LogicException::class);
        $receipt->update(['document_no' => 'altro']);
    }

    public function test_movements_cannot_be_changed_or_deleted()
    {
        $this->receive([$this->item('40', [$this->black->id => 2])]);
        $movement = StockMovement::query()->sole();

        foreach ([fn () => $movement->forceFill(['qty' => 5])->save(), fn () => $movement->delete()] as $attempt) {
            try {
                $attempt();
                $this->fail('Il movimento è cambiato.');
            } catch (LogicException) {
                $this->assertDatabaseHas('stock_movements', ['id' => $movement->id, 'qty' => 2]);
            }
        }
    }

    public function test_an_error_while_confirming_leaves_everything_as_it_was()
    {
        $receipt = $this->draft([$this->item('40', [$this->black->id => 2, $this->white->id => 1])]);
        // Fallisce sul secondo movimento, quando il primo è già scritto.
        StockMovement::created(function (): void {
            if (StockMovement::query()->count() === 2) {
                throw new RuntimeException('guasto');
            }
        });

        $this->confirm($receipt)->assertServerError();

        $this->assertFalse($receipt->refresh()->isConfirmed());
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('stock_levels', 0);
        $this->assertSame('0.0000', $this->black->refresh()->avg_cost);
    }

    public function test_confirming_updates_the_last_cost_and_links_a_new_supplier()
    {
        $other = Variant::factory()->create();
        $this->product->suppliers()->attach($this->supplier, ['supplier_code' => 'RS/1', 'last_cost_cents' => 100, 'lead_days' => 7, 'min_qty' => 6]);

        $this->receive([
            $this->item('41,50', [$this->black->id => 1]),
            $this->item('12', [$other->id => 1]),
        ]);

        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $this->product->id, 'supplier_id' => $this->supplier->id,
            'supplier_code' => 'RS/1', 'last_cost_cents' => 4150, 'lead_days' => 7, 'min_qty' => 6,
        ]);
        $this->assertDatabaseHas('product_supplier', [
            'product_id' => $other->product_id, 'supplier_id' => $this->supplier->id, 'last_cost_cents' => 1200,
        ]);
        $this->assertDatabaseCount('product_supplier', 2);
    }

    public function test_the_last_line_decides_the_last_cost()
    {
        // Bianco ha l'id più alto, ma è scritto per primo.
        $this->receive([
            $this->item('60', [$this->white->id => 1]),
            $this->item('30', [$this->black->id => 1]),
        ]);

        $this->assertDatabaseHas('product_supplier', ['product_id' => $this->product->id, 'last_cost_cents' => 3000]);
    }

    public function test_a_draft_is_changed_and_deleted()
    {
        $receipt = $this->draft([$this->item('40', [$this->black->id => 2])]);

        $this->put(route('receipts.update', $receipt), $this->data(
            [$this->item('35', [$this->white->id => 7])],
            ['location_id' => $this->shop->id, 'document_no' => ''],
        ))->assertSessionHasNoErrors()->assertRedirect(route('receipts.show', $receipt));

        $receipt->refresh();
        $this->assertSame($this->shop->id, $receipt->location_id);
        $this->assertNull($receipt->document_no);
        $this->assertSame([[$this->white->id, 7, 3500]], $receipt->lines->map(
            fn ($line) => [$line->variant_id, $line->qty, $line->unit_cost_cents],
        )->all());

        $this->delete(route('receipts.destroy', $receipt))->assertRedirect(route('receipts.index'));
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertDatabaseCount('goods_receipt_lines', 0);
    }

    public function test_wrong_values_are_refused()
    {
        $good = [$this->item('40', [$this->black->id => 1])];
        $save = fn (array $items, array $changes = []) => $this->post(route('receipts.store'), $this->data($items, $changes));

        $save($good, ['supplier_id' => ''])->assertSessionHasErrors('supplier_id');
        $save($good, ['supplier_id' => Supplier::factory()->inactive()->create()->id])->assertSessionHasErrors('supplier_id');
        $save($good, ['location_id' => Location::ofType(LocationType::Defective)->id])->assertSessionHasErrors('location_id');
        $save($good, ['received_at' => today()->addDay()->toDateString()])
            ->assertSessionHasErrors(['received_at' => 'La data di arrivo non può essere nel futuro.']);
        $save($good, ['received_at' => 'ieri'])->assertSessionHasErrors('received_at');
        $save([])->assertSessionHasErrors(['items' => 'Aggiungi almeno un articolo.']);
        $save($good, ['items' => 'x'])->assertSessionHasErrors('items');
        $save([$this->item('', [$this->black->id => 1])])->assertSessionHasErrors('items.0.unit_cost');
        $save([$this->item('0', [$this->black->id => 1])])->assertSessionHasErrors('items.0.unit_cost');
        $save([$this->item('40', [$this->black->id => '', $this->white->id => 0])])
            ->assertSessionHasErrors(['items.0.quantities' => 'Scrivi quanti pezzi sono arrivati.']);
        $save([$this->item('40', [$this->black->id => -1])])->assertSessionHasErrors('items.0.quantities.0.qty');
        $save([$this->item('40', [$this->black->id => '1,5'])])->assertSessionHasErrors('items.0.quantities.0.qty');
        $save([$this->item('40', [99999 => 1])])->assertSessionHasErrors('items.0.quantities.0.variant_id');

        $this->assertDatabaseCount('goods_receipts', 0);
    }

    public function test_a_draft_keeps_what_was_deactivated_later()
    {
        $receipt = $this->draft([$this->item('40', [$this->black->id => 2])]);
        $this->black->update(['active' => false]);
        $this->white->update(['active' => false]);
        $this->supplier->update(['active' => false]);

        $this->get(route('receipts.edit', $receipt))->assertInertia(fn (Assert $page) => $page
            ->component('receipts/form')
            ->has('suppliers', 1)
            ->has('products.0.variants', 1)
            ->where('products.0.variants.0.id', $this->black->id),
        );
        $this->put(route('receipts.update', $receipt), $this->data([$this->item('40', [$this->black->id => 3])]))
            ->assertSessionHasNoErrors();
        $this->put(route('receipts.update', $receipt), $this->data([$this->item('40', [$this->white->id => 3])]))
            ->assertSessionHasErrors('items.0.quantities.0.variant_id');
        $this->confirm($receipt);
        $this->assertSame(3, $this->stock($this->black, $this->warehouse));
    }

    public function test_pages_show_the_receipt()
    {
        $this->receive([$this->item('10', [$this->white->id => 1])]);
        $receipt = $this->draft([
            $this->item('40', [$this->black->id => 2, $this->white->id => 3]),
            $this->item('20', [$this->black->id => 1]),
        ], ['received_at' => '2026-01-15']);

        $this->get(route('receipts.index'))->assertInertia(fn (Assert $page) => $page
            ->component('receipts/index')
            ->has('receipts', 2)
            // La bozza resta in cima, anche se è più vecchia.
            ->where('receipts.0.id', $receipt->id)
            ->where('receipts.0.supplier', 'Rossi')
            ->where('receipts.0.location', 'Magazzino')
            ->where('receipts.0.confirmed', false)
            ->where('receipts.0.pieces', 6)
            ->where('receipts.0.total_cents', 22000)
            ->where('receipts.1.confirmed', true),
        );
        $this->get(route('receipts.show', $receipt))->assertInertia(fn (Assert $page) => $page
            ->component('receipts/show')
            ->where('receipt.received_at', '2026-01-15')
            ->where('receipt.confirmed_at', null)
            ->has('rows', 3)
            ->where('rows.0.color', 'Nero')
            ->where('rows.0.sizes.0.qty', 2)
            ->where('rows.2.unit_cost_cents', 2000),
        );
        $this->get(route('receipts.edit', $receipt))->assertInertia(fn (Assert $page) => $page
            ->has('receipt.items', 2)
            ->where('receipt.items.0.quantities', [
                ['variant_id' => $this->black->id, 'qty' => 2],
                ['variant_id' => $this->white->id, 'qty' => 3],
            ])
            ->where('products.0.last_costs', [['supplier_id' => $this->supplier->id, 'cents' => 1000]]),
        );
        $this->get(route('receipts.create'))->assertInertia(fn (Assert $page) => $page
            ->where('receipt', null)
            ->has('locations', 2)
            ->where('today', today()->toDateString()),
        );
    }

    public function test_articles_are_found_by_name_brand_and_code()
    {
        $hidden = Product::factory()->inactive()->create(['name' => 'Air Vecchia']);
        Variant::factory()->for($hidden)->create();
        Product::factory()->create(['name' => 'Air Senza Taglie']);
        $search = fn (string $text) => $this->getJson(route('receipts.products', ['cerca' => $text]))->assertOk()->json('products.*.id');

        $this->assertSame([$this->product->id], $search('air'));
        $this->assertSame([$this->product->id], $search("{$this->product->brand->name} max"));
        $this->assertSame([$this->product->id], $search($this->white->qr_code));
        $this->assertSame([], $search('sandalo'));
        $this->assertSame([], $search(''));
    }

    public function test_the_product_page_shows_average_cost_stock_and_history()
    {
        $this->receive([$this->item('40', [$this->black->id => 10])], ['received_at' => '2026-01-10']);
        $this->receive([$this->item('52', [$this->black->id => 5])], ['received_at' => '2026-02-10']);
        $this->draft([$this->item('99', [$this->black->id => 1, $this->white->id => 1])]);

        $this->get(route('products.costs.show', $this->product))->assertInertia(fn (Assert $page) => $page
            ->component('products/costs')
            ->has('variants', 2)
            ->where('variants.0.color', 'Bianco')
            ->where('variants.0.stock', 0)
            ->where('variants.0.avg_cost', null)
            ->where('variants.1.stock', 15)
            ->where('variants.1.avg_cost', '44.0000')
            ->has('history', 2)
            ->where('history.0.unit_cost_cents', 5200)
            ->where('history.0.supplier', 'Rossi')
            ->where('history.1.received_at', '2026-01-10'),
        );
    }

    public function test_seller_never_sees_receipts_and_costs()
    {
        $receipt = $this->receive([$this->item('43,21', [$this->black->id => 2])]);
        $draft = $this->draft([$this->item('43,21', [$this->black->id => 1])]);
        $this->actingAs(User::factory()->create());

        $this->get(route('receipts.index'))->assertForbidden();
        $this->get(route('receipts.create'))->assertForbidden();
        $this->get(route('receipts.show', $receipt))->assertForbidden();
        $this->get(route('receipts.edit', $draft))->assertForbidden();
        $this->getJson(route('receipts.products', ['cerca' => 'air']))->assertForbidden();
        $this->get(route('products.costs.show', $this->product))->assertForbidden();
        $this->post(route('receipts.store'), $this->data([$this->item('1', [$this->black->id => 1])]))->assertForbidden();
        $this->put(route('receipts.update', $draft), $this->data([$this->item('1', [$this->black->id => 1])]))->assertForbidden();
        $this->delete(route('receipts.destroy', $draft))->assertForbidden();
        $this->confirm($draft)->assertForbidden();

        $this->assertFalse($draft->refresh()->isConfirmed());
        $this->get(route('articles.show', $this->black))
            ->assertOk()
            ->assertDontSee('43.21')
            ->assertDontSee('4321')
            ->assertDontSee('avg_cost');
    }

    public function test_stock_changes_only_inside_a_transaction()
    {
        // I test girano già in una transazione: qui si finge di esserne fuori.
        DB::shouldReceive('transactionLevel')->once()->andReturn(0);

        $this->expectException(LogicException::class);
        app(StockService::class)->lock([$this->black->id]);
    }
}
