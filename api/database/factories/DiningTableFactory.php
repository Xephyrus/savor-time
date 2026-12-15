<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\TableStatus;
use App\Models\DiningTable;
use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DiningTable>
 */
class DiningTableFactory extends Factory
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
            'area_name' => '大厅',
            'table_no' => fake()->unique()->numerify('A##'),
            'qr_token' => bin2hex(random_bytes(16)),
            'capacity' => 4,
            'status' => TableStatus::Free,
            'current_order_id' => null,
            'version' => 0,
        ];
    }

    public function occupied(): static
    {
        return $this->state(fn (): array => ['status' => TableStatus::Occupied]);
    }
}
