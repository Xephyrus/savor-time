<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\MemberAccount;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MemberAccount>
 */
class MemberAccountFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'user_id' => User::factory(),
            'points' => 0,
            'lifetime_points' => 0,
        ];
    }
}
