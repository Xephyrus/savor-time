<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Store>
 */
class StoreFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => 0,
            'name' => fake()->company().'店',
            'contact_phone' => fake()->numerify('1##########'),
            'address' => fake()->address(),
            'business_hours' => ['open' => '10:00', 'close' => '22:00'],
            'status' => 1,
            'pay_mode' => 1,
            'wx_mch_id' => null,
            'wx_sub_mch_id' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['status' => 0]);
    }
}
