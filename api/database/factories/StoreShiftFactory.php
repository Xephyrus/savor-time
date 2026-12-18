<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Store;
use App\Models\StoreShift;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StoreShift>
 */
class StoreShiftFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'opened_by_user_id' => User::factory(),
            'closed_by_user_id' => null,
            'status' => StoreShift::STATUS_OPEN,
            'opening_note' => null,
            'closing_note' => null,
            'opened_at' => now(),
            'closed_at' => null,
            'summary' => null,
        ];
    }
}
