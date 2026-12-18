<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\ErrorCode;
use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Dish;
use App\Models\DishSku;
use App\Models\MemberAccount;
use App\Models\MemberStoredValueTransaction;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\Store;
use App\Models\User;
use App\Services\Orders\OrderExpiryService;
use App\Services\Payment\PaymentService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class MemberStoredValueOrderTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_order_redeems_stored_value_and_cancel_or_expiry_restores_balance(): void
    {
        $this->travelTo('2026-12-18 09:00:00');
        $user = User::factory()->create();
        [$store, $sku] = $this->makeCatalog();
        $account = MemberAccount::factory()->create([
            'store_id' => $store->getKey(),
            'user_id' => $user->getKey(),
            'stored_value_balance' => 5000,
            'lifetime_stored_value' => 5000,
        ]);

        $first = $this->apiActingAs($user)->postJson('/api/orders', $this->payload($store, $sku, 'stored-cancel-0001', 1000))
            ->assertCreated()
            ->assertJsonPath('data.total_amount', 3600)
            ->assertJsonPath('data.discount_amount', 1000)
            ->assertJsonPath('data.pay_amount', 2600)
            ->assertJsonPath('data.stored_value_used', 1000);
        $firstOrder = Order::query()->where('order_no', $first->json('data.order_no'))->firstOrFail();
        $this->assertSame(4000, $account->fresh()->stored_value_balance);
        $this->assertDatabaseHas('member_stored_value_transactions', [
            'order_id' => $firstOrder->getKey(),
            'amount' => -1000,
            'type' => MemberStoredValueTransaction::TYPE_REDEEM,
        ]);

        $this->apiActingAs($user)->postJson("/api/orders/{$firstOrder->order_no}/cancel")->assertOk();
        $this->assertSame(OrderStatus::Closed, $firstOrder->fresh()->status);
        $this->assertSame(5000, $account->fresh()->stored_value_balance);
        $this->assertSame(10, $sku->fresh()->stock);
        $this->assertDatabaseHas('member_stored_value_transactions', [
            'order_id' => $firstOrder->getKey(),
            'amount' => 1000,
            'type' => MemberStoredValueTransaction::TYPE_RESTORE,
        ]);

        $second = $this->apiActingAs($user)->postJson('/api/orders', $this->payload($store, $sku, 'stored-expire-0001', 1000))
            ->assertCreated();
        $secondOrder = Order::query()->where('order_no', $second->json('data.order_no'))->firstOrFail();
        $this->assertSame(4000, $account->fresh()->stored_value_balance);
        $this->travelTo('2026-12-18 09:16:00');
        $result = $this->app->make(OrderExpiryService::class)->closeExpired();
        $this->assertSame(1, $result['closed']);
        $this->assertSame(OrderStatus::Closed, $secondOrder->fresh()->status);
        $this->assertSame(5000, $account->fresh()->stored_value_balance);
        $this->assertDatabaseCount('member_stored_value_transactions', 4);
    }

    public function test_stored_value_rejects_insufficient_or_over_limit_amount_without_side_effects(): void
    {
        $this->travelTo('2026-12-18 09:00:00');
        $user = User::factory()->create();
        [$store, $sku] = $this->makeCatalog();
        $account = MemberAccount::factory()->create([
            'store_id' => $store->getKey(),
            'user_id' => $user->getKey(),
            'stored_value_balance' => 5000,
            'lifetime_stored_value' => 5000,
        ]);

        $this->apiActingAs($user)->postJson('/api/orders', $this->payload($store, $sku, 'stored-fail-0001', 5001))
            ->assertStatus(422)
            ->assertJsonPath('code', ErrorCode::InsufficientStoredValue->value);
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(10, $sku->fresh()->stock);
        $this->assertSame(5000, $account->fresh()->stored_value_balance);
        $this->assertDatabaseCount('member_stored_value_transactions', 0);

        $this->apiActingAs($user)->postJson('/api/orders', $this->payload($store, $sku, 'stored-fail-0002', 3600))
            ->assertStatus(422)
            ->assertJsonPath('code', ErrorCode::InsufficientStoredValue->value);
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(5000, $account->fresh()->stored_value_balance);
    }

    public function test_stored_value_combines_with_points_and_leaves_at_least_one_cent_to_pay(): void
    {
        $this->travelTo('2026-12-18 09:00:00');
        $user = User::factory()->create();
        [$store, $sku] = $this->makeCatalog();
        $account = MemberAccount::factory()->create([
            'store_id' => $store->getKey(),
            'user_id' => $user->getKey(),
            'points' => 500,
            'stored_value_balance' => 5000,
            'lifetime_stored_value' => 5000,
        ]);

        $this->apiActingAs($user)->postJson('/api/orders', [
            ...$this->payload($store, $sku, 'stored-combo-0001', 1000),
            'points_to_use' => 300,
        ])->assertCreated()
            ->assertJsonPath('data.total_amount', 3600)
            ->assertJsonPath('data.discount_amount', 1300)
            ->assertJsonPath('data.pay_amount', 2300)
            ->assertJsonPath('data.points_used', 300)
            ->assertJsonPath('data.stored_value_used', 1000);
        $this->assertSame(200, $account->fresh()->points);
        $this->assertSame(4000, $account->fresh()->stored_value_balance);
        $this->assertDatabaseCount('member_point_transactions', 1);
        $this->assertDatabaseCount('member_stored_value_transactions', 1);
    }

    public function test_refund_restores_used_stored_value_once(): void
    {
        $user = User::factory()->create();
        $store = Store::factory()->create();
        $account = MemberAccount::factory()->create([
            'store_id' => $store->getKey(),
            'user_id' => $user->getKey(),
            'stored_value_balance' => 4000,
            'lifetime_stored_value' => 5000,
        ]);
        $order = Order::factory()->for($store)->for($user)->create([
            'status' => OrderStatus::Refunding,
            'total_amount' => 3600,
            'discount_amount' => 1000,
            'pay_amount' => 2600,
            'paid_amount' => 2600,
            'stored_value_used' => 1000,
            'version' => 1,
        ]);
        PaymentTransaction::factory()->create([
            'store_id' => $store->getKey(),
            'order_id' => $order->getKey(),
            'order_no' => $order->order_no,
            'out_trade_no' => $order->order_no,
            'transaction_id' => 'wx-pay-stored-value',
            'channel' => 'wechat',
            'type' => PaymentTransaction::TYPE_PAYMENT,
            'amount' => 2600,
            'status' => PaymentTransaction::STATUS_SUCCESS,
        ]);
        PaymentTransaction::factory()->create([
            'store_id' => $store->getKey(),
            'order_id' => $order->getKey(),
            'order_no' => $order->order_no,
            'out_trade_no' => 'RF'.$order->order_no,
            'channel' => 'wechat',
            'type' => PaymentTransaction::TYPE_REFUND,
            'amount' => 2600,
            'status' => PaymentTransaction::STATUS_PENDING,
            'raw_notify' => ['previous_status' => OrderStatus::Paid->value],
        ]);
        $payments = $this->app->make(PaymentService::class);
        $resource = [
            'out_refund_no' => 'RF'.$order->order_no,
            'out_trade_no' => $order->order_no,
            'refund_id' => 'wx-refund-stored-value-001',
            'refund_status' => 'SUCCESS',
            'amount' => ['refund' => 2600, 'total' => 2600],
        ];

        $payments->applyRefundResource($resource);
        $this->assertSame(OrderStatus::Refunded, $order->fresh()->status);
        $this->assertSame(5000, $account->fresh()->stored_value_balance);
        $this->assertDatabaseHas('member_stored_value_transactions', [
            'order_id' => $order->getKey(),
            'amount' => 1000,
            'type' => MemberStoredValueTransaction::TYPE_RESTORE,
            'remark' => '退款返还储值',
        ]);

        $payments->applyRefundResource($resource);
        $this->assertSame(5000, $account->fresh()->stored_value_balance);
        $this->assertDatabaseCount('member_stored_value_transactions', 1);
    }

    /**
     * @return array{0: Store, 1: DishSku}
     */
    private function makeCatalog(): array
    {
        $store = Store::factory()->create();
        $category = Category::factory()->for($store)->create();
        $dish = Dish::factory()->for($store)->for($category)->create(['price' => 1800, 'status' => 1]);
        $sku = DishSku::factory()->for($store)->for($dish)->create([
            'price' => 1800,
            'stock' => 10,
            'status' => 1,
            'sold_out' => 0,
        ]);

        return [$store, $sku];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Store $store, DishSku $sku, string $token, int $storedValue): array
    {
        return [
            'store_id' => $store->getKey(),
            'order_type' => 2,
            'client_token' => $token,
            'stored_value_to_use' => $storedValue,
            'items' => [['sku_id' => $sku->getKey(), 'quantity' => 2]],
        ];
    }
}
