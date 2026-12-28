<?php

namespace Tests\Feature\Stock;

use App\Enums\LocationType;
use App\Enums\MovementReason;
use App\Models\Location;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Variant;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use InvalidArgumentException;
use Tests\Concerns\ChecksStock;
use Tests\TestCase;

class AdjustmentTest extends TestCase
{
    use ChecksStock, RefreshDatabase;

    private User $admin;

    private Variant $variant;

    private Location $shop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
        $this->variant = Variant::factory()->create();
        $this->shop = Location::ofType(LocationType::Shop);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function adjust(string $direction, int $qty, array $changes = []): TestResponse
    {
        return $this->post(route('adjustments.store'), [
            'location_id' => $this->shop->id,
            'direction' => $direction,
            'motive' => 'Scatola rovinata',
            'quantities' => [['variant_id' => $this->variant->id, 'qty' => $qty]],
            ...$changes,
        ]);
    }

    public function test_an_adjustment_has_location_quantity_motive_and_user()
    {
        $this->adjust('aggiungi', 4)->assertSessionHasNoErrors()->assertRedirect(route('adjustments.index'));
        $this->adjust('togli', 1)->assertSessionHasNoErrors();

        $this->assertSame(3, $this->stock($this->variant, $this->shop));
        $this->assertStockMatchesMovements();

        $movement = StockMovement::query()->latest('id')->firstOrFail();
        $this->assertSame(MovementReason::Adjustment, $movement->reason);
        $this->assertSame(-1, $movement->qty);
        $this->assertSame($this->shop->id, $movement->location_id);
        $this->assertSame('Scatola rovinata', $movement->note);
        $this->assertSame($this->admin->id, $movement->user_id);
        $this->assertNull($movement->source_type);

        $this->get(route('adjustments.index'))->assertInertia(fn (Assert $page) => $page
            ->component('adjustments/index')
            ->has('adjustments', 2)
            ->where('adjustments.0.qty', -1)
            ->where('adjustments.0.motive', 'Scatola rovinata')
            ->where('adjustments.0.location', 'Negozio')
            ->where('adjustments.0.user', $this->admin->name),
        );
        $this->get(route('adjustments.create'))->assertInertia(fn (Assert $page) => $page->component('adjustments/form'));
    }

    public function test_missing_values_are_refused()
    {
        $this->adjust('aggiungi', 1, ['location_id' => ''])->assertSessionHasErrors('location_id');
        $this->adjust('aggiungi', 1, ['motive' => ' '])->assertSessionHasErrors(['motive' => 'Scrivi il motivo della rettifica.']);
        $this->adjust('', 1)->assertSessionHasErrors('direction');
        $this->adjust('aggiungi', 0)->assertSessionHasErrors('quantities');
        $this->adjust('togli', -1)->assertSessionHasErrors('quantities.0.qty');

        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_going_below_zero_needs_a_second_yes()
    {
        $this->adjust('togli', 1)->assertSessionHasErrors('shortage');
        $this->assertDatabaseCount('stock_movements', 0);

        $this->adjust('togli', 1, ['accept_shortage' => true])->assertSessionHasNoErrors();
        $this->assertSame(-1, $this->stock($this->variant, $this->shop));
    }

    public function test_a_movement_without_document_must_have_a_motive()
    {
        $this->expectException(InvalidArgumentException::class);

        DB::transaction(fn () => app(StockService::class)->move(
            $this->variant->id, $this->shop, 1, MovementReason::Adjustment, null, $this->admin,
        ));
    }

    public function test_seller_cannot_adjust()
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('adjustments.index'))->assertForbidden();
        $this->get(route('adjustments.create'))->assertForbidden();
        $this->adjust('aggiungi', 1)->assertForbidden();
        $this->assertDatabaseCount('stock_movements', 0);
    }
}
