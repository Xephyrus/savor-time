<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Dish;
use App\Models\DishSku;
use App\Models\MemberAccount;
use App\Models\MemberPointTransaction;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\PrintJob;
use App\Models\Store;
use App\Models\User;
use App\Services\Orders\OrderExpiryService;
use App\Services\Payment\PaymentService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class MemberPointOrderTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_order_redeems_points_and_payment_awards_points_idempotently(): void
    {
        $this->travelTo('2026-12-16 09:00:00');
        config([
            'services.wechat.mini_app_id' => 'wx-test-appid',
            'services.wechat.pay.mch_id' => 'mch-test-001',
        ]);
        $user = User::factory()->create();
        [$store, $sku] = $this->makeCatalog();
        $account = MemberAccount::factory()->create([
            'store_id' => $store->getKey(),
            'user_id' => $user->getKey(),
            'points' => 500,
            'lifetime_points' => 0,
        ]);

        $response = $this->apiActingAs($user)->postJson('/api/orders', $this->payload($store, $sku, 'points-order-0001', 300))
            ->assertCreated()
            ->assertJsonPath('data.total_amount', 3600)
            ->assertJsonPath('data.discount_amount', 300)
            ->assertJsonPath('data.pay_amount', 3300)
            ->assertJsonPath('data.points_used', 300)
            ->assertJsonPath('data.points_earned', 0);
        $order = Order::query()->where('order_no', $response->json('data.order_no'))->firstOrFail();
        $this->assertSame(200, $account->fresh()->points);
        $this->assertSame(0, $account->fresh()->lifetime_points);
        $this->assertDatabaseHas('member_point_transactions', [
            'order_id' => $order->getKey(),
            'user_id' => $user->getKey(),
            'points' => -300,
            'type' => MemberPointTransaction::TYPE_REDEEM,
        ]);
        $this->assertSame(8, $sku->fresh()->stock);

        $transaction = PaymentTransaction::factory()->create([
            'store_id' => $store->getKey(),
            'order_id' => $order->getKey(),
            'order_no' => $order->order_no,
            'out_trade_no' => $order->order_no,
            'transaction_id' => null,
            'channel' => 'wechat',
            'type' => PaymentTransaction::TYPE_PAYMENT,
            'amount' => 3300,
            'status' => PaymentTransaction::STATUS_PENDING,
        ]);
        $resource = [
            'appid' => 'wx-test-appid',
            'mchid' => 'mch-test-001',
            'out_trade_no' => $order->order_no,
            'transaction_id' => 'wx-txn-points-001',
            'trade_state' => 'SUCCESS',
            'amount' => ['total' => 3300, 'currency' => 'CNY'],
            'success_time' => '2026-12-16T09:01:00+08:00',
        ];
        $payments = $this->app->make(PaymentService::class);
        $payments->applyPaymentResource($resource);

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertSame(33, $order->fresh()->points_earned);
        $this->assertSame(233, $account->fresh()->points);
        $this->assertSame(33, $account->fresh()->lifetime_points);
        $this->assertDatabaseHas('member_point_transactions', [
            'order_id' => $order->getKey(),
            'points' => 33,
            'type' => MemberPointTransaction::TYPE_EARN,
        ]);
        $this->assertSame(2, PrintJob::query()->where('order_id', $order->getKey())->count());

        $payments->applyPaymentResource($resource);
        $this->assertSame(233, $account->fresh()->points);
        $this->assertSame(233, $account->fresh()->points);
        $this->assertSame(PaymentTransaction::STATUS_SUCCESS, $transaction->fresh()->status);
        $this->assertDatabaseCount('member_point_transactions', 2);
    }

    public function test_order_rejects_insufficient_or_over_limit_points_without_side_effects(): void
    {
        $this->travelTo('2026-12-16 09:00:00');
        $user = User::factory()->create();
        [$store, $sku] = $this->makeCatalog();
        $account = MemberAccount::factory()->create([
            'store_id' => $store->getKey(),
            'user_id' => $user->getKey(),
            'points' => 100,
        ]);

        $this->apiActingAs($user)->postJson('/api/orders', $this->payload($store, $sku, 'points-fail-0001', 101))
            ->assertStatus(422)
            ->assertJsonPath('code', 42240);
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(10, $sku->fresh()->stock);
        $this->assertSame(100, $account->fresh()->points);

        $account->update(['points' => 5000]);
        $this->apiActingAs($user)->postJson('/api/orders', $this->payload($store, $sku, 'points-fail-0002', 3600))
            ->assertStatus(422)
            ->assertJsonPath('code', 42240);
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(10, $sku->fresh()->stock);
        $this->assertSame(5000, $account->fresh()->points);
        $this->assertDatabaseCount('member_point_transactions', 0);
    }

    public function test_cancel_and_expiry_restore_redeemed_points(): void
    {
        $this->travelTo('2026-12-16 09:00:00');
        $user = User::factory()->create();
        [$store, $sku] = $this->makeCatalog();
        $account = MemberAccount::factory()->create([
            'store_id' => $store->getKey(),
            'user_id' => $user->getKey(),
            'points' => 500,
        ]);
        $first = $this->apiActingAs($user)->postJson('/api/orders', $this->payload($store, $sku, 'points-cancel-0001', 300))
            ->assertCreated();
        $firstOrder = Order::query()->where('order_no', $first->json('data.order_no'))->firstOrFail();
        $this->assertSame(200, $account->fresh()->points);

        $this->apiActingAs($user)->postJson("/api/orders/{$firstOrder->order_no}/cancel")->assertOk();
        $this->assertSame(OrderStatus::Closed, $firstOrder->fresh()->status);
        $this->assertSame(500, $account->fresh()->points);
        $this->assertSame(10, $sku->fresh()->stock);
        $this->assertDatabaseHas('member_point_transactions', [
            'order_id' => $firstOrder->getKey(),
            'points' => 300,
            'type' => MemberPointTransaction::TYPE_RESTORE,
        ]);

        $second = $this->apiActingAs($user)->postJson('/api/orders', $this->payload($store, $sku, 'points-expire-0001', 300))
            ->assertCreated();
        $secondOrder = Order::query()->where('order_no', $second->json('data.order_no'))->firstOrFail();
        $this->assertSame(200, $account->fresh()->points);
        $this->travelTo('2026-12-16 09:16:00');
        $result = $this->app->make(OrderExpiryService::class)->closeExpired();
        $this->assertSame(1, $result['closed']);
        $this->assertSame(OrderStatus::Closed, $secondOrder->fresh()->status);
        $this->assertSame(500, $account->fresh()->points);
        $this->assertSame(10, $sku->fresh()->stock);
        $this->assertDatabaseCount('member_point_transactions', 4);
    }

    public function test_refund_restores_used_points_and_reverses_earned_points_once(): void
    {
        $user = User::factory()->create();
        $store = Store::factory()->create();
        $account = MemberAccount::factory()->create([
            'store_id' => $store->getKey(),
            'user_id' => $user->getKey(),
            'points' => 200,
            'lifetime_points' => 33,
        ]);
        $order = Order::factory()->for($store)->for($user)->create([
            'status' => OrderStatus::Refunding,
            'total_amount' => 3600,
            'discount_amount' => 300,
            'pay_amount' => 3300,
            'paid_amount' => 3300,
            'points_used' => 300,
            'points_earned' => 33,
            'version' => 1,
        ]);
        PaymentTransaction::factory()->create([
            'store_id' => $store->getKey(),
            'order_id' => $order->getKey(),
            'order_no' => $order->order_no,
            'out_trade_no' => $order->order_no,
            'transaction_id' => 'wx-pay-points',
            'channel' => 'wechat',
            'type' => PaymentTransaction::TYPE_PAYMENT,
            'amount' => 3300,
            'status' => PaymentTransaction::STATUS_SUCCESS,
        ]);
        PaymentTransaction::factory()->create([
            'store_id' => $store->getKey(),
            'order_id' => $order->getKey(),
            'order_no' => $order->order_no,
            'out_trade_no' => 'RF'.$order->order_no,
            'channel' => 'wechat',
            'type' => PaymentTransaction::TYPE_REFUND,
            'amount' => 3300,
            'status' => PaymentTransaction::STATUS_PENDING,
            'raw_notify' => ['previous_status' => OrderStatus::Paid->value],
        ]);
        $payments = $this->app->make(PaymentService::class);
        $resource = [
            'out_refund_no' => 'RF'.$order->order_no,
            'out_trade_no' => $order->order_no,
            'refund_id' => 'wx-refund-points-001',
            'refund_status' => 'SUCCESS',
            'amount' => ['refund' => 3300, 'total' => 3300],
        ];

        $payments->applyRefundResource($resource);

        $this->assertSame(OrderStatus::Refunded, $order->fresh()->status);
        $this->assertSame(467, $account->fresh()->points);
        $this->assertSame(0, $account->fresh()->lifetime_points);
        $this->assertDatabaseHas('member_point_transactions', [
            'order_id' => $order->getKey(),
            'points' => 300,
            'type' => MemberPointTransaction::TYPE_RESTORE,
        ]);
        $this->assertDatabaseHas('member_point_transactions', [
            'order_id' => $order->getKey(),
            'points' => -33,
            'type' => MemberPointTransaction::TYPE_REFUND_REVERSAL,
        ]);

        $payments->applyRefundResource($resource);
        $this->assertSame(467, $account->fresh()->points);
        $this->assertDatabaseCount('member_point_transactions', 2);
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
    private function payload(Store $store, DishSku $sku, string $token, int $points): array
    {
        return [
            'store_id' => $store->getKey(),
            'order_type' => 2,
            'client_token' => $token,
            'points_to_use' => $points,
            'items' => [['sku_id' => $sku->getKey(), 'quantity' => 2]],
        ];
    }
}
