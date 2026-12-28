<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\SizeSystem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'parent_id' => null,
            'size_system_id' => fn () => SizeSystem::query()->where('name', 'Scarpe EU')->firstOrFail()->id,
        ];
    }
}
