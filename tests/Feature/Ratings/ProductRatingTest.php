<?php

namespace Tests\Feature\Ratings;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductRating;
use App\Models\RatingCriterion;
use App\Models\User;
use App\Support\CriteriaTree;
use App\Support\RatingStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesRatings;
use Tests\TestCase;

class ProductRatingTest extends TestCase
{
    use MakesRatings, RefreshDatabase;

    private User $anna;

    private Category $shoes;

    private Product $product;

    private RatingCriterion $sole;

    private RatingCriterion $comfort;

    private RatingCriterion $life;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-12 10:00:00');
        $this->anna = User::factory()->admin()->create(['name' => 'Anna']);
        $this->actingAs($this->anna);
        $this->shoes = Category::factory()->create(['name' => 'Scarpe']);
        $this->product = Product::factory()->for($this->shoes)->create(['name' => 'Runner']);
        ['Suola' => $this->sole, 'Comfort' => $this->comfort, 'Durata' => $this->life] = $this->criteria($this->shoes, 'Suola', 'Comfort', 'Durata');
    }

    /** @param  array{0: int|null, 1?: string|null}  $seen */
    private function vote(RatingCriterion $criterion, ?int $score, ?string $note = null, array $seen = [null]): TestResponse
    {
        return $this->from(route('products.ratings.edit', $this->product))->put(route('products.ratings.update', $this->product), ['votes' => [$criterion->id => [
            'score' => $score,
            'note' => $note,
            'seen_score' => $seen[0],
            'seen_note' => $seen[1] ?? null,
        ]]]);
    }

    /** @return array{int|null, int, int} media in decimi, voti, criteri */
    private function score(?Product $product = null): array
    {
        $product = ($product ?? $this->product)->fresh();
        assert($product !== null);

        return array_values((new RatingStats(new CriteriaTree))->scores([$product])[$product->id]->toArray());
    }

    public function test_without_votes_there_is_no_average()
    {
        $this->get(route('products.ratings.edit', $this->product))->assertInertia(fn (Assert $page) => $page
            ->component('products/ratings')
            ->where('score', ['average_tenths' => null, 'votes' => 0, 'criteria' => 3])
            ->where('defects', ['percent_tenths' => null, 'sold' => 0, 'defective' => 0, 'reliable' => false])
            ->where('criteria.0.rating', null)
            ->has('others', 0));
    }

    public function test_votes_can_be_partial_and_completed_changed_and_removed_later()
    {
        $this->vote($this->sole, 5, 'Gomma piena')->assertSessionHasNoErrors()->assertRedirect(route('products.ratings.edit', $this->product));
        $this->assertSame([50, 1, 3], $this->score());

        $this->vote($this->comfort, 4);
        $this->assertSame([45, 2, 3], $this->score());

        $bruno = User::factory()->admin()->create(['name' => 'Bruno']);
        $this->travelTo('2027-01-13 09:00:00');
        $this->actingAs($bruno);
        $this->vote($this->sole, 2, 'Si consuma', [5, 'Gomma piena'])->assertSessionHasNoErrors();

        $this->get(route('products.ratings.edit', $this->product))->assertInertia(fn (Assert $page) => $page
            ->where('criteria.0.rating.score', 2)
            ->where('criteria.0.rating.note', 'Si consuma')
            ->where('criteria.0.rating.user', 'Bruno')
            ->where('criteria.0.rating.updated_at', now()->toIso8601String())
            // Il voto non toccato resta di chi l'ha scritto.
            ->where('criteria.1.rating.user', 'Anna')
            ->where('score', ['average_tenths' => 30, 'votes' => 2, 'criteria' => 3]));

        $this->vote($this->sole, null, null, [2, 'Si consuma'])->assertSessionHasNoErrors();
        $this->assertSame([40, 1, 3], $this->score());
        $this->assertDatabaseCount('product_ratings', 1);
    }

    public function test_only_whole_scores_from_one_to_five_are_accepted()
    {
        foreach ([0, 6, -1, 3.5, 'tre'] as $wrong) {
            $this->from('/')->put(route('products.ratings.update', $this->product), ['votes' => [$this->sole->id => ['score' => $wrong]]])
                ->assertSessionHasErrors("votes.{$this->sole->id}.score");
        }

        $this->vote($this->sole, null, 'Solo una nota')->assertSessionHasErrors("votes.{$this->sole->id}.score");
        $this->vote($this->sole, 3, str_repeat('a', 501))->assertSessionHasErrors("votes.{$this->sole->id}.note");
        $this->assertDatabaseCount('product_ratings', 0);
    }

    public function test_a_criterion_of_another_category_or_switched_off_is_refused()
    {
        ['Tessuto' => $fabric] = $this->criteria(Category::factory()->create(), 'Tessuto');
        $this->switchCriterion($this->life, false);

        foreach ([$fabric, $this->life] as $criterion) {
            $this->vote($criterion, 4)->assertInertiaFlash('toast.type', 'error');
        }

        $this->assertDatabaseCount('product_ratings', 0);
    }

    public function test_two_people_on_different_criteria_keep_both_votes()
    {
        $this->vote($this->sole, 4);
        $this->actingAs(User::factory()->admin()->create());
        $this->vote($this->comfort, 2);

        $this->assertSame([30, 2, 3], $this->score());
    }

    public function test_the_second_person_on_the_same_criterion_is_warned_before_covering_the_vote()
    {
        $this->vote($this->sole, 4, 'Buona');
        $this->actingAs(User::factory()->admin()->create(['name' => 'Bruno']));

        // La pagina di Bruno mostrava ancora il criterio senza voto.
        $this->vote($this->sole, 1)->assertSessionHasErrors(["votes.{$this->sole->id}" => 'Nel frattempo Anna ha salvato 4 («Buona»). Controlla: se salvi di nuovo vale il tuo.']);
        $this->assertSame([40, 1, 3], $this->score());

        // Con un voto in conflitto non si salva neppure l'altro.
        $this->put(route('products.ratings.update', $this->product), ['votes' => [
            $this->sole->id => ['score' => 1],
            $this->comfort->id => ['score' => 5],
        ]])->assertSessionHasErrors("votes.{$this->sole->id}");
        $this->assertDatabaseCount('product_ratings', 1);

        // Ora l'ha visto: conferma.
        $this->vote($this->sole, 1, null, [4, 'Buona'])->assertSessionHasNoErrors();
        $this->assertSame([10, 1, 3], $this->score());
    }

    public function test_the_same_vote_from_two_people_is_not_a_conflict_and_stays_of_the_first()
    {
        $this->vote($this->sole, 4);
        $this->actingAs(User::factory()->admin()->create());
        $this->vote($this->sole, 4)->assertSessionHasNoErrors();

        $this->assertSame($this->anna->id, ProductRating::query()->sole()->user_id);
    }

    public function test_a_vote_removed_by_someone_else_is_reported()
    {
        $this->vote($this->sole, 4);
        $this->vote($this->sole, null, null, [4]);

        $this->vote($this->sole, 5, null, [4])->assertSessionHasErrors("votes.{$this->sole->id}");
        $this->assertDatabaseCount('product_ratings', 0);
    }

    public function test_a_switched_off_criterion_leaves_the_average_but_keeps_its_votes()
    {
        $this->rate($this->product, [$this->sole->id => 5, $this->comfort->id => 2]);
        $this->switchCriterion($this->comfort, false);
        $this->assertSame([50, 1, 2], $this->score());

        $this->get(route('products.ratings.edit', $this->product))->assertInertia(fn (Assert $page) => $page
            ->has('criteria', 2)
            ->has('others', 1)
            ->where('others.0.name', 'Comfort')
            ->where('others.0.active', false)
            ->where('others.0.score', 2));

        $this->switchCriterion($this->comfort, true);
        $this->assertSame([35, 2, 3], $this->score());
    }

    public function test_a_moved_product_keeps_its_votes_and_counts_only_the_criteria_of_its_category()
    {
        $this->rate($this->product, [$this->sole->id => 5, $this->comfort->id => 4]);
        $running = Category::factory()->create(['parent_id' => $this->shoes->id]);
        $shirts = Category::factory()->create();
        ['Tessuto' => $fabric] = $this->criteria($shirts, 'Tessuto');
        $move = fn (Category $category) => $this->product->update(['category_id' => $category->id]);

        // Stessi criteri: non cambia niente.
        $move($running);
        $this->assertSame([45, 2, 3], $this->score());

        $move($shirts);
        $this->assertSame([null, 0, 1], $this->score());
        $this->rate($this->product, [$fabric->id => 1]);
        $this->assertSame([10, 1, 1], $this->score());
        $this->get(route('products.ratings.edit', $this->product))->assertInertia(fn (Assert $page) => $page->has('others', 2));

        $move($this->shoes);
        $this->assertSame([45, 2, 3], $this->score());
        $this->assertDatabaseCount('product_ratings', 3);
    }

    public function test_a_moved_category_follows_the_criteria_of_its_new_place()
    {
        $boots = Category::factory()->create(['parent_id' => $this->shoes->id]);
        $winter = Category::factory()->create(['parent_id' => $boots->id]);
        $product = Product::factory()->for($winter)->create();
        $this->rate($product, [$this->sole->id => 4]);
        $clothes = Category::factory()->create();
        $this->criteria($clothes, 'Tessuto', 'Cuciture');
        $move = fn (?Category $parent) => $this->put(route('categories.update', $boots), [
            'name' => $boots->name,
            'parent_id' => $parent?->id,
            'size_system_id' => $boots->size_system_id,
        ])->assertSessionHasNoErrors();

        $move($clothes);
        $this->assertSame([null, 0, 2], $this->score($product));
        $move(null);
        $this->assertSame([null, 0, 0], $this->score($product));
        $move($this->shoes);
        $this->assertSame([40, 1, 3], $this->score($product));
    }

    public function test_own_criteria_of_a_subcategory_replace_the_ones_above()
    {
        $running = Category::factory()->create(['parent_id' => $this->shoes->id]);
        $product = Product::factory()->for($running)->create();
        $this->rate($product, [$this->sole->id => 2]);
        ['Grip' => $grip] = $this->criteria($running, 'Grip');
        $this->assertSame([null, 0, 1], $this->score($product));

        $this->rate($product, [$grip->id => 5]);
        $this->assertSame([50, 1, 1], $this->score($product));

        $this->switchCriterion($grip, false);
        $this->assertSame([20, 1, 3], $this->score($product));
    }

    public function test_seller_cannot_open_vote_or_read_any_rating()
    {
        $this->rate($this->product, [$this->sole->id => 4]);
        $this->actingAs(User::factory()->create());

        foreach ([
            route('ratings.index'),
            route('ratings.compare', ['prodotti' => $this->product->id]),
            route('products.ratings.edit', $this->product),
            route('categories.criteria.edit', $this->shoes),
        ] as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->put(route('products.ratings.update', $this->product), ['votes' => [$this->sole->id => ['score' => 1]]])->assertForbidden();
        $this->put(route('categories.criteria.update', $this->shoes), ['known' => [], 'criteria' => []])->assertForbidden();
        $this->assertSame(4, ProductRating::query()->sole()->score);
    }
}
