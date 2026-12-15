<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Dish;
use App\Models\DishSku;
use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DishSku>
 */
class DishSkuFactory extends Factory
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
            'dish_id' => Dish::factory(),
            'spec_name' => '默认',
            'price' => fake()->numberBetween(800, 6800),
            'stock' => -1,
            'sold_out' => 0,
            'status' => 1,
            'version' => 0,
        ];
    }
}
