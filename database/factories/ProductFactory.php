<?php

namespace Database\Factories;

use App\Enums\PriceKind;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'brand_id' => Brand::factory(),
            'category_id' => Category::factory(),
            // Sempre a decine: i test cercano nelle pagine costi come 4321, che non devono somigliare a un prezzo.
            'base_price_cents' => fake()->numberBetween(100, 2000) * 10,
            'vat_rate' => 22,
            'active' => true,
        ];
    }

    /** Come nell'app: ogni prodotto ha nello storico il prezzo in vigore. */
    public function configure(): static
    {
        return $this->afterCreating(function (Product $product): void {
            $product->priceHistory()->create([
                'price_cents' => $product->base_price_cents,
                'kind' => PriceKind::List,
                'valid_from' => now(),
            ]);
        });
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'active' => false,
        ]);
    }
}
