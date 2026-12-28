<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\Variant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Variant>
 */
class VariantFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'color' => 'Nero',
            'size_id' => fn (array $attributes) => Product::query()
                ->whereKey($attributes['product_id'])
                ->firstOrFail()
                ->category->sizeSystem->sizes()->firstOrFail()->id,
            'active' => true,
        ];
    }
}
