<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Dish;
use App\Models\DishSku;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderItem>
 */
class OrderItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $price = fake()->numberBetween(800, 6800);

        return [
            'order_id' => Order::factory(),
            'store_id' => Store::factory(),
            'dish_id' => Dish::factory(),
            'sku_id' => DishSku::factory(),
            'dish_name' => fake()->words(2, true),
            'spec_name' => '默认',
            'unit_price' => $price,
            'quantity' => 1,
            'amount' => $price,
            'attrs' => null,
        ];
    }
}
