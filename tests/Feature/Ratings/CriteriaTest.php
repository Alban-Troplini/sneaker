<?php

namespace Tests\Feature\Ratings;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductRating;
use App\Models\RatingCriterion;
use App\Models\User;
use App\Support\CriteriaTree;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesRatings;
use Tests\TestCase;

class CriteriaTest extends TestCase
{
    use MakesRatings, RefreshDatabase;

    private Category $shoes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
        $this->shoes = Category::factory()->create(['name' => 'Scarpe']);
    }

    /** @return list<string> */
    private function valid(Category $category): array
    {
        return (new CriteriaTree)->of($category->id)->pluck('name')->all();
    }

    public function test_starting_lists_are_only_proposed()
    {
        $this->get(route('categories.criteria.edit', $this->shoes))->assertInertia(fn (Assert $page) => $page
            ->component('categories/criteria')
            ->has('criteria', 0)
            ->where('inherited', null)
            ->where('proposals.0.criteria', ['Materiali', 'Suola', 'Ammortizzazione', 'Comfort', 'Durata'])
            ->where('proposals.1.criteria', ['Tessuto', 'Cuciture', 'Vestibilità', 'Tenuta ai lavaggi']));

        $this->assertDatabaseCount('rating_criteria', 0);
        $this->assertDatabaseCount('categories', 1);
    }

    public function test_criteria_are_created_renamed_reordered_and_removed()
    {
        $this->put(route('categories.criteria.update', $this->shoes), [
            'known' => [],
            'criteria' => [
                ['id' => null, 'name' => 'Materiali', 'active' => true],
                ['id' => null, 'name' => 'Sula', 'active' => true],
                ['id' => null, 'name' => 'Durata', 'active' => true],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect(route('categories.criteria.edit', $this->shoes));
        [$materials, $sole, $life] = RatingCriterion::query()->orderBy('sort_order')->get()->all();

        $this->put(route('categories.criteria.update', $this->shoes), [
            'known' => [$materials->id, $sole->id, $life->id],
            'criteria' => [
                ['id' => $life->id, 'name' => 'Durata', 'active' => true],
                ['id' => $sole->id, 'name' => 'Suola', 'active' => false],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertSame(
            [[$life->id, 'Durata', true], [$sole->id, 'Suola', false]],
            RatingCriterion::query()->orderBy('sort_order')->get()->map(fn (RatingCriterion $row) => [$row->id, $row->name, $row->active])->all(),
        );
    }

    public function test_wrong_lists_are_explained()
    {
        $send = fn (array $criteria) => $this->put(route('categories.criteria.update', $this->shoes), ['known' => [], 'criteria' => $criteria]);

        $send([['id' => null, 'name' => 'Suola', 'active' => true], ['id' => null, 'name' => 'suola', 'active' => false]])->assertSessionHasErrors('criteria.1.name');
        $send([['id' => null, 'name' => ' ', 'active' => true]])->assertSessionHasErrors('criteria.0.name');
        $send([['id' => null, 'name' => str_repeat('a', 61), 'active' => true]])->assertSessionHasErrors('criteria.0.name');
        $this->assertDatabaseCount('rating_criteria', 0);
    }

    public function test_a_used_criterion_is_switched_off_but_never_deleted()
    {
        ['Suola' => $sole, 'Durata' => $life] = $this->criteria($this->shoes, 'Suola', 'Durata');
        $this->rate(Product::factory()->for($this->shoes)->create(), [$sole->id => 4]);

        $send = fn (array $criteria) => $this->put(route('categories.criteria.update', $this->shoes), ['known' => [$sole->id, $life->id], 'criteria' => $criteria]);

        // Anche il criterio senza voti resta: si salva tutto o niente.
        $send([])->assertInertiaFlash('toast.type', 'error');
        $this->assertDatabaseCount('rating_criteria', 2);

        $send([['id' => $sole->id, 'name' => 'Suola', 'active' => false]])->assertInertiaFlash('toast.type', 'success');
        $this->assertSame([false], RatingCriterion::query()->get()->pluck('active')->all());
        $this->assertSame([4], ProductRating::query()->pluck('score')->all());
    }

    public function test_a_page_left_behind_does_not_undo_the_work_of_someone_else()
    {
        ['Suola' => $sole] = $this->criteria($this->shoes, 'Suola');
        $this->criteria($this->shoes, 'Comfort');

        $this->put(route('categories.criteria.update', $this->shoes), [
            'known' => [$sole->id],
            'criteria' => [['id' => $sole->id, 'name' => 'Altro', 'active' => true]],
        ])->assertInertiaFlash('toast.type', 'error');

        $this->assertSame(['Suola', 'Comfort'], $this->valid($this->shoes));
    }

    public function test_a_criterion_of_another_category_cannot_be_taken()
    {
        $shirts = Category::factory()->create();
        ['Tessuto' => $fabric] = $this->criteria($shirts, 'Tessuto');

        $this->put(route('categories.criteria.update', $this->shoes), [
            'known' => [$fabric->id],
            'criteria' => [['id' => $fabric->id, 'name' => 'Rubato', 'active' => true]],
        ])->assertInertiaFlash('toast.type', 'error');

        $this->assertSame(['Tessuto'], $this->valid($shirts));
    }

    public function test_the_nearest_category_with_active_criteria_wins_at_any_depth()
    {
        $running = Category::factory()->create(['name' => 'Running', 'parent_id' => $this->shoes->id]);
        $trail = Category::factory()->create(['name' => 'Trail', 'parent_id' => $running->id]);
        $this->assertSame([], $this->valid($trail));

        $this->criteria($this->shoes, 'Suola', 'Comfort');
        $this->assertSame(['Suola', 'Comfort'], $this->valid($trail));

        // I due elenchi non si sommano.
        ['Grip' => $grip] = $this->criteria($running, 'Grip');
        $this->assertSame(['Grip'], $this->valid($trail));
        $this->assertSame(['Grip'], $this->valid($running));
        $this->assertSame(['Suola', 'Comfort'], $this->valid($this->shoes));

        // Tutti disattivati: tornano quelli sopra.
        $this->switchCriterion($grip, false);
        $this->assertSame(['Suola', 'Comfort'], $this->valid($trail));
    }

    public function test_the_page_tells_which_votes_would_stop_counting()
    {
        $running = Category::factory()->create(['name' => 'Running', 'parent_id' => $this->shoes->id]);
        $trail = Category::factory()->create(['name' => 'Trail', 'parent_id' => $running->id]);
        ['Suola' => $sole, 'Comfort' => $comfort] = $this->criteria($this->shoes, 'Suola', 'Comfort');
        $this->rate(Product::factory()->for($trail)->create(), [$sole->id => 4, $comfort->id => 5]);
        $this->rate(Product::factory()->for($this->shoes)->create(), [$sole->id => 4]);

        $this->get(route('categories.criteria.edit', $running))->assertInertia(fn (Assert $page) => $page
            ->where('inherited.path', 'Scarpe')
            ->where('inherited.criteria', ['Suola', 'Comfort'])
            ->where('inherited.voted_products', 1)
            ->where('followers', ['Scarpe / Running / Trail'])
            ->where('top.path', 'Scarpe'));

        $this->criteria($running, 'Grip');
        $this->get(route('categories.criteria.edit', $running))->assertInertia(fn (Assert $page) => $page->where('inherited.voted_products', 0));
        $this->get(route('categories.criteria.edit', $this->shoes))->assertInertia(fn (Assert $page) => $page
            ->where('criteria.0.votes', 2)
            ->where('followers', []));
    }

    public function test_a_category_goes_away_with_its_unused_criteria_but_stays_if_they_have_votes()
    {
        $old = Category::factory()->create();
        $this->criteria($old, 'Suola');
        $this->delete(route('categories.destroy', $old))->assertRedirect(route('categories.index'));
        $this->assertDatabaseCount('rating_criteria', 0);

        ['Suola' => $sole] = $this->criteria($this->shoes, 'Suola');
        $product = Product::factory()->for($this->shoes)->create();
        $this->rate($product, [$sole->id => 3]);
        $product->update(['category_id' => Category::factory()->create()->id]);

        $this->delete(route('categories.destroy', $this->shoes))->assertInertiaFlash('toast.type', 'error');
        $this->assertModelExists($this->shoes);
        $this->assertDatabaseCount('product_ratings', 1);
    }
}
