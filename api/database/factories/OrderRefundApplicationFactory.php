<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Order;
use App\Models\OrderRefundApplication;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderRefundApplication>
 */
class OrderRefundApplicationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'order_id' => Order::factory(),
            'user_id' => User::factory(),
            'reason' => '临时有事，申请退款',
            'status' => OrderRefundApplication::STATUS_PENDING,
            'review_note' => null,
            'reviewed_by_user_id' => null,
            'reviewed_at' => null,
        ];
    }
}
