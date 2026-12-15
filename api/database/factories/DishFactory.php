<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Category;
use App\Models\Dish;
use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Dish>
 */
class DishFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'category_id' => Category::factory(),
            'name' => fake()->words(2, true),
            'description' => fake()->sentence(),
            'cover_url' => null,
            'price' => fake()->numberBetween(800, 6800),
            'is_recommend' => 0,
            'status' => 1,
            'sort' => 0,
        ];
    }
}
