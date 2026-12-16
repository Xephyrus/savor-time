<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Coupon;
use App\Models\Store;
use App\Models\User;
use App\Models\UserCoupon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserCoupon>
 */
class UserCouponFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'coupon_id' => Coupon::factory(),
            'store_id' => Store::factory(),
            'user_id' => User::factory(),
            'status' => UserCoupon::STATUS_UNUSED,
            'order_id' => null,
            'used_at' => null,
        ];
    }
}
