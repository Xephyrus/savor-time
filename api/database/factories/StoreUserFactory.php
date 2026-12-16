<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\StoreRole;
use App\Models\Store;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StoreUser>
 */
class StoreUserFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'user_id' => User::factory(),
            'role' => StoreRole::Manager,
            'status' => 1,
        ];
    }
}
