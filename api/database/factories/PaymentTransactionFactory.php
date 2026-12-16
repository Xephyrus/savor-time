<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentTransaction>
 */
class PaymentTransactionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'order_id' => Order::factory(),
            'order_no' => 'SO'.now()->format('YmdHis').strtoupper(fake()->unique()->lexify('??????')),
            'out_trade_no' => 'PAY'.fake()->unique()->numerify('################'),
            'transaction_id' => null,
            'channel' => 'wechat',
            'type' => PaymentTransaction::TYPE_PAYMENT,
            'amount' => 1800,
            'status' => PaymentTransaction::STATUS_PENDING,
            'raw_notify' => null,
        ];
    }
}
