<?php

namespace Tests\Feature\Catalog;

use App\Enums\Permission;
use App\Models\Category;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\Role;
use App\Models\User;
use App\Models\Variant;
use App\Services\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesPromotions;
use Tests\TestCase;

class PromotionManagementTest extends TestCase
{
    use MakesPromotions, RefreshDatabase;

    private Category $shoes;

    private Product $product;

    private Variant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-01 09:00:00');
        $this->actingAs($this->promoter());
        $this->shoes = Category::factory()->create(['name' => 'Scarpe']);
        $this->product = Product::factory()->for($this->shoes)->create(['name' => 'Runner', 'base_price_cents' => 10000]);
        $this->variant = Variant::factory()->for($this->product)->create();
        $this->travelTo('2026-12-01 09:00:00');
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function data(array $changes = []): array
    {
        return [
            'name' => 'Saldi', 'type' => 'percentuale', 'value' => '20', 'starts_at' => '2026-12-10T00:00', 'ends_at' => '2026-12-20T00:00',
            'active' => true, 'product_ids' => [$this->product->id], 'category_ids' => [], ...$changes,
        ];
    }

    public function test_admin_creates_changes_and_deletes_a_planned_promotion()
    {
        $this->post(route('promotions.store'), $this->data())->assertSessionHasNoErrors()->assertRedirect(route('promotions.index'));
        $promotion = Promotion::query()->sole();

        $this->put(route('promotions.update', $promotion), $this->data(['type' => 'prezzo_fisso', 'value' => '49,90', 'product_ids' => [], 'category_ids' => [$this->shoes->id]]))->assertSessionHasNoErrors();
        $this->assertSame(['4990 10/12 00:00:00 → 20/12 00:00:00'], $this->promotionHistory($this->product));

        $this->get(route('promotions.edit', $promotion))->assertInertia(fn (Assert $page) => $page
            ->component('promotions/form')
            ->where('promotion.status', 'futura')
            ->where('promotion.value', 4990)
            ->where('promotion.starts_at', '2026-12-10T00:00')
            ->where('promotion.category_ids', [$this->shoes->id])
            ->has('promotion.products', 0));

        $this->delete(route('promotions.destroy', $promotion))->assertRedirect(route('promotions.index'));
        $this->assertDatabaseCount('promotions', 0);
        $this->assertDatabaseCount('promotion_items', 0);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function mistakes(): array
    {
        return [
            'senza nome' => [['name' => ''], 'name'],
            'percentuale zero' => [['value' => '0'], 'value'],
            'percentuale 100' => [['value' => '100'], 'value'],
            'percentuale con i decimali' => [['value' => '12,5'], 'value'],
            'prezzo zero' => [['type' => 'prezzo_fisso', 'value' => '0'], 'value'],
            'prezzo non scritto' => [['type' => 'prezzo_fisso', 'value' => 'gratis'], 'value'],
            'tipo sconosciuto' => [['type' => '3x2'], 'type'],
            'fine uguale all\'inizio' => [['ends_at' => '2026-12-10T00:00'], 'ends_at'],
            'fine prima dell\'inizio' => [['ends_at' => '2026-12-09T00:00'], 'ends_at'],
            'fine già passata' => [['starts_at' => '2026-11-01T00:00', 'ends_at' => '2026-11-30T00:00'], 'ends_at'],
            'data non scritta' => [['starts_at' => 'domani'], 'starts_at'],
            'ora che non esiste' => [['starts_at' => '2027-03-28T02:30', 'ends_at' => '2027-04-01T00:00'], 'starts_at'],
            'ora che si ripete' => [['ends_at' => '2027-10-31T02:30'], 'ends_at'],
            'nessun articolo' => [['product_ids' => []], 'items'],
            'prodotto che non c\'è' => [['product_ids' => [999999]], 'product_ids.0'],
            'categoria che non c\'è' => [['category_ids' => [999999]], 'category_ids.0'],
        ];
    }

    /** @param  array<string, mixed>  $changes */
    #[DataProvider('mistakes')]
    public function test_wrong_data_is_refused_also_in_the_preview(array $changes, string $field)
    {
        $this->post(route('promotions.store'), $this->data($changes))->assertSessionHasErrors($field);
        $this->postJson(route('promotions.preview'), $this->data($changes))->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('promotions', 0);
    }

    public function test_the_hours_around_the_clock_change_are_accepted()
    {
        $this->post(route('promotions.store'), $this->data(['starts_at' => '2027-03-28T01:59', 'ends_at' => '2027-03-28T03:00']))->assertSessionHasNoErrors();
        $this->post(route('promotions.store'), $this->data(['starts_at' => '2027-10-31T01:59', 'ends_at' => '2027-10-31T03:00']))->assertSessionHasNoErrors();
    }

    public function test_once_started_only_the_end_can_change()
    {
        $promotion = $this->promote([$this->product], 20, '2026-12-10 00:00', '2026-12-20 00:00');
        // La pagina era aperta da prima dell'inizio.
        $this->travelTo('2026-12-10 00:00:00');
        $this->put(route('promotions.update', $promotion), $this->data(['value' => '90']))->assertRedirect();
        $this->delete(route('promotions.destroy', $promotion))->assertRedirect();
        $this->assertSame(20, $promotion->refresh()->value);
        $this->assertSame(8000, $this->priceNow($this->variant));

        $this->put(route('promotions.end', $promotion), ['ends_at' => '2026-12-09T00:00'])->assertSessionHasErrors('ends_at');
        $this->put(route('promotions.end', $promotion), ['ends_at' => '2026-12-15T00:00'])->assertSessionHasNoErrors();
        $this->assertSame(['8000 10/12 00:00:00 → 15/12 00:00:00'], $this->promotionHistory($this->product));

        $this->travelTo('2026-12-12 10:00:00');
        $this->post(route('promotions.stop', $promotion))->assertRedirect(route('promotions.index'));
        $this->assertSame(10000, $this->priceNow($this->variant));

        // Finita: non si tocca più.
        $this->post(route('promotions.stop', $promotion));
        $this->put(route('promotions.end', $promotion), ['ends_at' => '2026-12-30T00:00']);
        $this->put(route('promotions.update', $promotion), $this->data());
        $this->delete(route('promotions.destroy', $promotion));
        $this->assertSame('2026-12-12 10:00:00', $promotion->refresh()->ends_at->format('Y-m-d H:i:s'));
        $this->assertSame(['8000 10/12 00:00:00 → 12/12 10:00:00'], $this->promotionHistory($this->product));
    }

    public function test_the_list_groups_promotions_by_the_clock_and_a_copy_has_no_dates()
    {
        $running = $this->promote([$this->shoes, $this->product], 20, '2026-12-01 09:00', '2026-12-20 00:00', 'Adesso');
        $this->promote([$this->product], 20, '2026-12-10 00:00', '2026-12-20 00:00', 'Poi');
        $this->promote([$this->product], 20, '2026-12-10 00:00', '2026-12-20 00:00', 'Bozza', active: false);

        $this->get(route('promotions.index'))->assertInertia(fn (Assert $page) => $page
            ->component('promotions/index')
            ->has('running', 1)->where('running.0.name', 'Adesso')->where('running.0.items', ['Scarpe', 'Runner'])->where('running.0.discount', '−20%')
            ->where('planned.0.name', 'Poi')->where('inactive.0.name', 'Bozza')->has('ended', 0));

        $this->travelTo('2026-12-25 00:00:00');
        $this->get(route('promotions.index'))->assertInertia(fn (Assert $page) => $page->has('running', 0)->has('planned', 0)->has('inactive', 1)->has('ended', 2));
        $this->get(route('promotions.create', ['copia' => $running->id]))->assertInertia(fn (Assert $page) => $page->where('promotion', null)->where('copy.value', 20)->has('copy.products', 1));
    }

    public function test_the_preview_shows_prices_and_warnings_and_saves_nothing()
    {
        $gold = Variant::factory()->for($this->product)->create(['color' => 'Oro']);
        app(PricingService::class)->setVariantPrice($gold, 3000, $this->promoter());
        // 65,57 € senza IVA fanno 80 € con l'IVA al 22%.
        $this->variant->forceFill(['avg_cost' => '65.6000'])->save();
        $this->promote([$this->product], 30, '2026-12-12 00:00', '2026-12-13 00:00', 'Lampo');

        $this->postJson(route('promotions.preview'), $this->data(['type' => 'prezzo_fisso', 'value' => '80', 'category_ids' => [$this->shoes->id]]))
            ->assertOk()
            ->assertJsonPath('products', 1)
            ->assertJsonPath('total', 2)
            ->assertJsonPath('rows.0.list_price_cents', 10000)
            ->assertJsonPath('rows.0.price_cents', 8000)
            ->assertJsonPath('rows.0.lowest', ['cents' => 10000, 'since' => null])
            ->assertJsonPath('rows.0.better.name', 'Lampo')
            ->assertJsonPath('rows.0.better.price_cents', 7000)
            ->assertJsonPath('rows.0.below_cost', true)
            ->assertJsonPath('rows.1.variant', "Oro {$gold->size->value}")
            ->assertJsonPath('rows.1.price_cents', 3000)
            ->assertJsonPath('rows.1.below_cost', false)
            ->assertJsonPath('better', 2)
            ->assertJsonPath('unchanged', 1)
            ->assertJsonPath('below_cost', 1)
            ->assertDontSee('65.6');
        $this->assertDatabaseCount('promotions', 1);

        // Un centesimo di costo in meno e si è di nuovo sopra.
        $this->variant->forceFill(['avg_cost' => '65.5700'])->save();
        $this->postJson(route('promotions.preview'), $this->data(['type' => 'prezzo_fisso', 'value' => '80']))->assertJsonPath('below_cost', 0);
    }

    public function test_the_preview_ignores_the_promotion_being_changed()
    {
        $promotion = $this->promote([$this->product], 50, '2026-12-05 00:00', '2026-12-20 00:00');

        $this->postJson(route('promotions.preview'), $this->data(['promotion_id' => $promotion->id]))
            ->assertJsonPath('rows.0.better', null)
            ->assertJsonPath('rows.0.lowest.cents', 10000);
    }

    public function test_without_the_costs_permission_the_preview_says_nothing_about_costs()
    {
        $role = (new Role)->forceFill(['name' => 'catalogo', 'permissions' => [Permission::ManageCatalog->value]]);
        $role->save();
        $this->variant->forceFill(['avg_cost' => '99.0000'])->save();
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));

        $this->postJson(route('promotions.preview'), $this->data())->assertOk()
            ->assertJsonMissingPath('below_cost')->assertJsonMissingPath('rows.0.below_cost')->assertDontSee('cost');
        $this->post(route('promotions.store'), $this->data())->assertSessionHasNoErrors()->assertRedirect(route('promotions.index'));
    }

    public function test_seller_cannot_see_or_change_promotions()
    {
        $promotion = $this->promote([$this->product], 20, '2026-12-01 09:00', '2026-12-20 00:00');
        $this->actingAs(User::factory()->create());

        foreach ([route('promotions.index'), route('promotions.create'), route('promotions.edit', $promotion), route('promotions.products')] as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->post(route('promotions.store'), $this->data())->assertForbidden();
        $this->postJson(route('promotions.preview'), $this->data())->assertForbidden();
        $this->put(route('promotions.update', $promotion), $this->data())->assertForbidden();
        $this->put(route('promotions.end', $promotion), ['ends_at' => '2026-12-30T00:00'])->assertForbidden();
        $this->post(route('promotions.stop', $promotion))->assertForbidden();
        $this->delete(route('promotions.destroy', $promotion))->assertForbidden();
    }

    public function test_the_price_page_shows_the_running_promotion_and_the_history()
    {
        $this->promote([$this->product], 20, '2026-12-05 00:00', '2026-12-10 00:00', 'Prima');
        $this->promote([$this->product], 30, '2026-12-20 00:00', '2026-12-30 00:00', 'Dopo');
        $this->travelTo('2026-12-06 00:00:00');

        $this->get(route('products.prices.edit', $this->product))->assertInertia(fn (Assert $page) => $page
            ->where('product.base_price_cents', 10000)
            ->has('promotions', 2)
            ->where('promotions.0.name', 'Prima')->where('promotions.0.running', true)->where('promotions.0.price_cents', 8000)->where('promotions.0.lowest.cents', 10000)
            ->where('promotions.1.name', 'Dopo')->where('promotions.1.running', false)
            ->has('history', 2)
            ->where('history.0.promotion', 'Prima')->where('history.0.in_force', true)
            ->where('history.1.promotion', null)->where('history.1.in_force', true));
    }

    public function test_sellers_see_both_prices_when_searching_and_never_the_costs()
    {
        $this->variant->forceFill(['avg_cost' => '43.2100'])->save();
        $this->promote([$this->shoes], 20, '2026-12-01 09:00', '2026-12-20 00:00');
        $this->actingAs(User::factory()->create());

        $this->get(route('articles.index', ['cerca' => 'Runner']))->assertDontSee('43.21')->assertInertia(fn (Assert $page) => $page
            ->where('products.0.price_cents', 8000)->where('products.0.list_price_cents', 10000)->where('products.0.promotion', 'Saldi')
            ->where('products.0.lowest.cents', 10000)->where('products.0.variants.0.price_cents', 8000));
        $this->get(route('articles.show', $this->variant->qr_code))->assertDontSee('43.21')->assertInertia(fn (Assert $page) => $page
            ->where('article.price_cents', 8000)->where('article.list_price_cents', 10000)->where('article.promotion', 'Saldi'));
        $this->getJson(route('till.products', ['cerca' => 'Runner']))->assertDontSee('43.21')
            ->assertJsonPath('products.0.price_cents', 8000)->assertJsonPath('products.0.list_price_cents', 10000);
    }

    public function test_a_category_used_by_a_promotion_is_not_deleted()
    {
        $empty = Category::factory()->create();
        $this->promote([$empty], 20, '2026-12-10 00:00', '2026-12-20 00:00');

        $this->delete(route('categories.destroy', $empty))->assertRedirect();
        $this->assertModelExists($empty);
    }
}
