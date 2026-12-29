<?php

namespace Tests\Feature\Catalog;

use App\Enums\PromotionType;
use App\Models\Category;
use App\Models\PriceHistory;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\User;
use App\Models\Variant;
use App\Services\PricingService;
use App\Services\PromotionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesPromotions;
use Tests\TestCase;

/**
 * Il prezzo valido, lo storico e il minimo a 30 giorni, con l'orologio che avanza.
 */
class PromotionPricingTest extends TestCase
{
    use MakesPromotions, RefreshDatabase;

    private PricingService $pricing;

    private User $admin;

    private Category $shoes;

    private Category $running;

    private Product $product;

    /** Segue il prezzo del modello. */
    private Variant $black;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-01 09:00:00');
        $this->pricing = app(PricingService::class);
        $this->admin = $this->promoter();
        $this->shoes = Category::factory()->create(['name' => 'Scarpe']);
        $this->running = Category::factory()->create(['name' => 'Running', 'parent_id' => $this->shoes->id]);
        $this->product = Product::factory()->for($this->running)->create(['base_price_cents' => 9990]);
        $this->black = Variant::factory()->for($this->product)->create(['color' => 'Nero']);
        $this->travelTo('2026-12-01 09:00:00');
    }

    private function ownPrice(int $cents): Variant
    {
        $variant = Variant::factory()->for($this->product)->create(['color' => 'Oro']);
        $this->pricing->setVariantPrice($variant, $cents, $this->admin);

        return $variant;
    }

    private function lowest(Variant $variant): ?int
    {
        return ($this->pricing->lowest([$variant->fresh(['product'])])[$variant->id] ?? null)?->cents;
    }

    /** @return array<string, array{string, string}> */
    public static function boundaries(): array
    {
        return [
            'di giorno' => ['2026-12-05 10:00:00', '2026-12-07 19:30:00'],
            'a mezzanotte' => ['2026-12-05 00:00:00', '2026-12-06 00:00:00'],
            'a Capodanno' => ['2026-12-31 12:00:00', '2027-01-01 00:00:00'],
            'attorno all\'ora legale' => ['2027-03-28 01:59:00', '2027-03-28 03:00:00'],
            'attorno all\'ora solare' => ['2027-10-31 01:59:00', '2027-10-31 03:00:00'],
        ];
    }

    #[DataProvider('boundaries')]
    public function test_it_starts_and_ends_by_itself_at_the_exact_second(string $from, string $to)
    {
        $this->promote([$this->product], 20, $from, $to);
        [$start, $end] = [strtotime($from), strtotime($to)];

        // In secondi veri, così vale anche quando un'ora salta o si ripete.
        foreach ([[$start - 1, 9990], [$start, 7992], [$start + 1, 7992], [$end - 1, 7992], [$end, 9990], [$end + 1, 9990]] as [$second, $price]) {
            $this->travelTo(now()->setTimestamp($second));
            $this->assertSame($price, $this->priceNow($this->black), now()->toIso8601String());
        }

        $this->assertSame(9990, $this->priceAt($this->black, date('Y-m-d H:i:s', $start - 1)));
        $this->assertSame(7992, $this->priceAt($this->black, $from));
        $this->assertSame(7992, $this->priceAt($this->black, date('Y-m-d H:i:s', $end - 1)));
        $this->assertSame(9990, $this->priceAt($this->black, $to));
    }

    public function test_the_repeated_hour_of_october_does_not_restart_a_stopped_promotion()
    {
        $this->promote([$this->product], 20, '2027-10-30 10:00', '2027-11-02 10:00');
        // Le 2:50 con l'ora legale; venti minuti dopo l'orologio segna le 2:10.
        $this->travelTo(now()->setTimestamp(strtotime('2027-10-31 01:50:00') + 3600));
        $this->assertSame('02:50', now()->format('H:i'));
        app(PromotionService::class)->stop(Promotion::query()->sole(), $this->admin);

        $this->travelTo(now()->setTimestamp(strtotime('2027-10-31 01:50:00') + 4800));
        $this->assertSame('02:10', now()->format('H:i'));
        $this->assertSame(9990, $this->priceNow($this->black));
    }

    public function test_the_percentage_is_rounded_once_to_the_nearest_cent_and_a_half_goes_up()
    {
        $discount = fn (int $percent, int $cents) => (new Promotion)->forceFill(['type' => PromotionType::Percent, 'value' => $percent])->discounted($cents);

        $this->assertSame(7992, $discount(20, 9990));
        $this->assertSame(6293, $discount(30, 8990));
        $this->assertSame(8495, $discount(15, 9994)); // 8494,9
        $this->assertSame(3, $discount(50, 5)); // 2,5
        $this->assertSame(1, $discount(99, 10)); // mai zero
        $this->assertSame(99_999, $discount(99, 9_999_999) - 1); // 99.999,99
    }

    public function test_a_fixed_price_never_raises_the_price_and_the_variant_price_comes_first()
    {
        $gold = $this->ownPrice(14990);
        $cheap = Variant::factory()->for($this->product)->create(['color' => 'Outlet']);
        $this->pricing->setVariantPrice($cheap, 3990, $this->admin);
        $this->promote([$this->product], 5990, '2026-12-01 09:00', '2026-12-10 09:00', type: PromotionType::Fixed);

        $this->assertSame([5990, 5990, 3990], [$this->priceNow($this->black), $this->priceNow($gold), $this->priceNow($cheap)]);
        $this->assertNull($this->pricing->quote($cheap->fresh())->promotionId);
        $this->assertSame([], $this->promotionHistory($this->product, $cheap));

        $this->promote([$this->product], 50, '2026-12-02 09:00', '2026-12-03 09:00', 'Metà');
        $this->travelTo('2026-12-02 12:00:00');
        $this->assertSame([4995, 5990, 1995], [$this->priceNow($this->black), $this->priceNow($gold), $this->priceNow($cheap)]);
        $this->assertSame('Metà', $this->pricing->quote($this->black->fresh())->promotion);
    }

    public function test_a_category_includes_its_subcategories_also_when_products_and_categories_move()
    {
        $this->promote([$this->shoes], 10, '2026-12-01 09:00', '2026-12-31 09:00');
        $this->assertSame(8991, $this->priceNow($this->black));

        $this->actingAs($this->admin);
        $other = Category::factory()->create(['name' => 'Maglie']);
        $data = ['name' => $this->product->name, 'brand_id' => $this->product->brand_id, 'base_price' => '99,90', 'vat_rate' => 22, 'active' => true];

        $this->travelTo('2026-12-02 09:00:00');
        $this->put(route('products.update', $this->product), [...$data, 'category_id' => $other->id])->assertSessionHasNoErrors();
        $this->assertSame(9990, $this->priceNow($this->black));

        $this->travelTo('2026-12-03 09:00:00');
        $this->put(route('products.update', $this->product), [...$data, 'category_id' => $this->running->id])->assertSessionHasNoErrors();
        $this->assertSame(8991, $this->priceNow($this->black));

        $this->travelTo('2026-12-04 09:00:00');
        $this->put(route('categories.update', $this->running), ['name' => 'Running', 'parent_id' => null, 'size_system_id' => $this->running->size_system_id])->assertSessionHasNoErrors();
        $this->assertSame(9990, $this->priceNow($this->black));

        // Un prodotto nuovo in una categoria in promozione nasce già scontato.
        $this->post(route('products.store'), [...$data, 'name' => 'Nuova', 'category_id' => $this->shoes->id])->assertSessionHasNoErrors();
        $new = Variant::factory()->for(Product::query()->where('name', 'Nuova')->sole())->create();
        $this->assertSame(8991, $this->priceNow($new));

        $this->assertSame([
            '8991 01/12 09:00:00 → 02/12 09:00:00',
            '8991 03/12 09:00:00 → 04/12 09:00:00',
        ], $this->promotionHistory($this->product));
        $this->assertSame([8991, 9990, 8991, 9990], array_map(fn (string $day) => $this->priceAt($this->black, "2026-12-{$day} 12:00"), ['01', '02', '03', '04']));
    }

    public function test_only_the_best_of_overlapping_promotions_applies()
    {
        $this->promote([$this->shoes], 20, '2026-12-02 00:00', '2026-12-12 00:00', 'Lunga');
        $this->promote([$this->product], 30, '2026-12-05 00:00', '2026-12-07 00:00', 'Lampo');
        $this->promote([$this->product], 10, '2026-12-01 09:00', '2026-12-20 00:00', 'Debole');
        $this->promote([$this->product], 20, '2026-12-08 00:00', '2026-12-10 00:00', 'Pari');

        $this->assertSame([
            '8991 01/12 09:00:00 → 02/12 00:00:00',
            '7992 02/12 00:00:00 → 05/12 00:00:00',
            '6993 05/12 00:00:00 → 07/12 00:00:00',
            '7992 07/12 00:00:00 → 12/12 00:00:00',
            '8991 12/12 00:00:00 → 20/12 00:00:00',
        ], $this->promotionHistory($this->product));

        // A pari prezzo resta quella che c'era già.
        $this->travelTo('2026-12-09 00:00:00');
        $this->assertSame('Lunga', $this->pricing->quote($this->black->fresh())->promotion);

        app(PromotionService::class)->stop(Promotion::query()->where('name', 'Lunga')->sole(), $this->admin);
        $this->assertSame('Pari', $this->pricing->quote($this->black->fresh())->promotion);
        $this->assertSame(7992, $this->priceNow($this->black));
    }

    public function test_changing_the_list_price_during_a_promotion_keeps_price_and_history_right()
    {
        $this->promote([$this->product], 20, '2026-12-02 00:00', '2026-12-12 00:00');
        $this->travelTo('2026-12-05 10:00:00');
        $this->pricing->setBasePrice($this->product->fresh(), 5000, $this->admin);
        $this->assertSame(4000, $this->priceNow($this->black));

        $this->travelTo('2026-12-06 10:00:00');
        $this->pricing->setVariantPrice($this->black->fresh(), 8000, $this->admin);
        $this->assertSame(6400, $this->priceNow($this->black));

        $this->travelTo('2026-12-07 10:00:00');
        $this->pricing->setVariantPrice($this->black->fresh(), null, $this->admin);
        $this->assertSame(4000, $this->priceNow($this->black));

        $this->assertSame(
            [9990, 7992, 4000, 6400, 4000, 5000],
            array_map(fn (string $moment) => $this->priceAt($this->black, $moment), ['2026-12-01 23:59:59', '2026-12-05 09:59:59', '2026-12-05 10:00:01', '2026-12-06 12:00', '2026-12-08 12:00', '2026-12-12 00:00']),
        );
        $this->assertSame(['7992 02/12 00:00:00 → 05/12 10:00:00', '4000 05/12 10:00:00 → 12/12 00:00:00'], $this->promotionHistory($this->product));
        $this->assertSame(['6400 06/12 10:00:00 → 07/12 10:00:00'], $this->promotionHistory($this->product, $this->black));

        // Il listino di dicembre non è di prima della promozione: il minimo non cambia.
        $this->assertSame(9990, $this->lowest($this->black));
    }

    public function test_a_list_price_changed_before_the_start_updates_the_planned_price()
    {
        $this->promote([$this->product], 20, '2026-12-10 00:00', '2026-12-12 00:00');
        $this->travelTo('2026-12-05 10:00:00');
        $this->pricing->setBasePrice($this->product->fresh(), 5000, $this->admin);

        $this->assertSame(['4000 10/12 00:00:00 → 12/12 00:00:00'], $this->promotionHistory($this->product));
        $this->travelTo('2026-12-10 00:00:00');
        $this->assertSame(4000, $this->priceNow($this->black));
        $this->assertSame(5000, $this->lowest($this->black));
    }

    public function test_the_lowest_price_looks_only_at_the_30_days_before_the_start()
    {
        $this->travelTo('2026-12-02 00:00:00');
        $this->pricing->setBasePrice($this->product->fresh(), 7000, $this->admin);
        $this->travelTo('2026-12-04 00:00:00');
        $this->pricing->setBasePrice($this->product->fresh(), 12000, $this->admin);

        // Il 7000 è finito il 4 dicembre: conta per chi comincia prima del 3 gennaio.
        $this->promote([$this->product], 10, '2027-01-02 23:59', '2027-01-20 00:00');
        $this->travelTo('2027-01-10 00:00:00');
        $this->assertSame(7000, $this->lowest($this->black));

        app(PromotionService::class)->stop(Promotion::query()->sole(), $this->admin);
        $this->travelTo('2027-02-20 00:00:00');
        $this->promote([$this->product], 10, '2027-02-20 00:00', '2027-02-25 00:00', 'Dopo');
        $this->assertSame(12000, $this->lowest($this->black));
    }

    public function test_the_lowest_price_of_a_new_product_says_since_when()
    {
        $this->travelTo('2026-12-10 15:00:00');
        $product = Product::factory()->for($this->running)->create(['base_price_cents' => 8000]);
        $variant = Variant::factory()->for($product)->create();
        $this->promote([$product], 10, '2026-12-20 00:00', '2026-12-25 00:00');
        $this->travelTo('2026-12-21 00:00:00');
        $lowest = $this->pricing->lowest([$variant->fresh(['product'])])[$variant->id];
        $this->assertSame(['cents' => 8000, 'since' => '2026-12-10'], $lowest->toArray());

        // Messo in vendita quando la sua categoria era già in promozione: prima non aveva un prezzo.
        $this->promote([$this->running], 20, '2026-12-21 00:00', '2026-12-28 00:00', 'Categoria');
        $this->travelTo('2026-12-22 00:00:00');
        $late = (new Product)->forceFill(['name' => 'Tardi', 'brand_id' => $product->brand_id, 'category_id' => $this->running->id, 'vat_rate' => 22, 'active' => true]);
        $this->pricing->setBasePrice($late, 5000, $this->admin);
        $lateVariant = Variant::factory()->for($late)->create();
        $this->assertSame(4000, $this->priceNow($lateVariant));
        $this->assertNull($this->lowest($lateVariant));
    }

    public function test_the_lowest_price_of_a_variant_with_its_own_price()
    {
        $this->travelTo('2026-12-05 00:00:00');
        $gold = $this->ownPrice(14990);
        $this->promote([$this->product], 10, '2026-12-10 00:00', '2026-12-20 00:00');
        $this->travelTo('2026-12-11 00:00:00');

        // Fino al 5 dicembre costava come il modello.
        $this->assertSame(13491, $this->priceNow($gold));
        $this->assertSame(9990, $this->lowest($gold));

        app(PromotionService::class)->stop(Promotion::query()->sole(), $this->admin);
        $this->travelTo('2027-03-01 00:00:00');
        $this->promote([$this->product], 10, '2027-03-01 00:00', '2027-03-20 00:00', 'Primavera');
        $this->assertSame([14990, 9990], [$this->lowest($gold), $this->lowest($this->black)]);
    }

    public function test_the_lowest_price_of_close_and_overlapping_promotions_includes_the_discounted_one()
    {
        $this->promote([$this->product], 30, '2026-12-02 00:00', '2026-12-05 00:00', 'Prima');
        $this->promote([$this->product], 20, '2026-12-15 00:00', '2026-12-20 00:00', 'Vicina');
        $this->promote([$this->product], 40, '2026-12-17 00:00', '2026-12-18 00:00', 'Sopra');

        $this->travelTo('2026-12-03 00:00:00');
        $this->assertSame(9990, $this->lowest($this->black));
        $this->travelTo('2026-12-16 00:00:00');
        $this->assertSame(6993, $this->lowest($this->black));
        $this->travelTo('2026-12-17 12:00:00');
        $this->assertSame(6993, $this->lowest($this->black));

        // Finita quella sopra, "Vicina" riprende con lo stesso minimo: il suo inizio resta il 15.
        $this->travelTo('2026-12-19 00:00:00');
        $this->assertSame([7992, 6993], [$this->priceNow($this->black), $this->lowest($this->black)]);
        $this->travelTo('2026-12-21 00:00:00');
        $this->assertNull($this->lowest($this->black));
    }

    public function test_editing_moving_and_deleting_rewrite_only_the_future()
    {
        $service = app(PromotionService::class);
        $other = Product::factory()->create(['base_price_cents' => 1000]);
        $promotion = $this->promote([$this->product], 20, '2026-12-10 00:00', '2026-12-12 00:00');
        $this->assertSame(1, PriceHistory::query()->whereNotNull('promotion_id')->count());

        $service->update($promotion, $this->promotionDraft([$other], 50, '2026-12-11 00:00', '2026-12-13 00:00'), $this->admin);
        $this->assertSame([], $this->promotionHistory($this->product));
        $this->assertSame(['500 11/12 00:00:00 → 13/12 00:00:00'], $this->promotionHistory($other));

        $service->update($promotion, $this->promotionDraft([$other], 50, '2026-12-11 00:00', '2026-12-13 00:00', active: false), $this->admin);
        $this->assertSame([], $this->promotionHistory($other));
        $service->update($promotion, $this->promotionDraft([$other], 50, '2026-12-11 00:00', '2026-12-13 00:00'), $this->admin);

        $this->travelTo('2026-12-12 00:00:00');
        $service->moveEnd($promotion, now()->addDays(3)->toImmutable(), $this->admin);
        $this->assertSame(['500 11/12 00:00:00 → 15/12 00:00:00'], $this->promotionHistory($other));
        $service->stop($promotion, $this->admin);
        $this->assertSame(['500 11/12 00:00:00 → 12/12 00:00:00'], $this->promotionHistory($other));

        $later = $this->promote([$this->product], 20, '2026-12-20 00:00', '2026-12-22 00:00');
        $service->delete($later, $this->admin);
        $this->assertSame([], $this->promotionHistory($this->product));
        $this->assertModelMissing($later);
    }

    public function test_a_late_start_begins_now_and_not_in_the_past()
    {
        $promotion = $this->promote([$this->product], 20, '2026-11-20 00:00', '2026-12-12 00:00');

        $this->assertSame('2026-12-01 09:00:00', $promotion->fresh()->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame(9990, $this->priceAt($this->black, '2026-11-25 00:00'));
        $this->assertSame(7992, $this->priceNow($this->black));
    }
}
