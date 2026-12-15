<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $amount = fake()->numberBetween(1000, 20000);

        return [
            'order_no' => 'SO'.now()->format('YmdHis').strtoupper(fake()->unique()->lexify('??????')),
            'store_id' => Store::factory(),
            'table_id' => null,
            'table_no' => null,
            'user_id' => User::factory(),
            'order_type' => OrderType::DineIn,
            'status' => OrderStatus::WaitPay,
            'total_amount' => $amount,
            'discount_amount' => 0,
            'pay_amount' => $amount,
            'paid_amount' => 0,
            'refund_amount' => 0,
            'coupon_id' => null,
            'remark' => null,
            'tableware_count' => 0,
            'dining_count' => 1,
            'pay_trade_no' => null,
            'paid_at' => null,
            'expire_at' => now()->addMinutes(15),
            'completed_at' => null,
            'version' => 0,
        ];
    }
}
