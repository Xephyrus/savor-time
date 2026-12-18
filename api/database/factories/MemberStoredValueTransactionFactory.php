<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\MemberStoredValueTransaction;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MemberStoredValueTransaction>
 */
class MemberStoredValueTransactionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'user_id' => User::factory(),
            'order_id' => null,
            'amount' => 1000,
            'type' => MemberStoredValueTransaction::TYPE_ADMIN_ADJUST,
            'remark' => null,
        ];
    }
}
