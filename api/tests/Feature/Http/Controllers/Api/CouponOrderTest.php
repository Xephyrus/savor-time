<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Dish;
use App\Models\DishSku;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\Store;
use App\Models\User;
use App\Models\UserCoupon;
use App\Services\Orders\OrderExpiryService;
use App\Services\Payment\PaymentService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class CouponOrderTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_order_applies_coupon_discount_and_marks_user_coupon_used_idempotently(): void
    {
        $this->travelTo('2026-12-16 09:00:00');
        $user = User::factory()->create();
        [$store, $sku] = $this->makeCatalog();
        $coupon = Coupon::factory()->for($store)->create(['amount' => 500, 'min_order_amount' => 2000]);
        $userCoupon = $this->grant($coupon, $user);
        $payload = $this->orderPayload($store, $sku, $userCoupon, 'coupon-order-token-0001');

        $response = $this->apiActingAs($user)->postJson('/api/orders', $payload)
            ->assertCreated()
            ->assertJsonPath('data.total_amount', 3600)
            ->assertJsonPath('data.discount_amount', 500)
            ->assertJsonPath('data.pay_amount', 3100)
            ->assertJsonPath('data.user_coupon_id', $userCoupon->getKey());
        $order = Order::query()->where('order_no', $response->json('data.order_no'))->firstOrFail();
        $this->assertDatabaseHas('orders', [
            'id' => $order->getKey(),
            'coupon_id' => $coupon->getKey(),
            'user_coupon_id' => $userCoupon->getKey(),
            'discount_amount' => 500,
            'pay_amount' => 3100,
        ]);
        $this->assertDatabaseHas('user_coupons', [
            'id' => $userCoupon->getKey(),
            'status' => UserCoupon::STATUS_USED,
            'order_id' => $order->getKey(),
        ]);
        $this->assertNotNull($userCoupon->fresh()->used_at);
        $this->assertSame(8, $sku->fresh()->stock);

        $this->apiActingAs($user)->postJson('/api/orders', $payload)
            ->assertCreated()
            ->assertJsonPath('data.order_no', $order->order_no)
            ->assertJsonPath('data.pay_amount', 3100);
        $this->assertDatabaseCount('orders', 1);
        $this->assertSame(8, $sku->fresh()->stock);

        $payload['client_token'] = 'coupon-order-token-0002';
        $this->apiActingAs($user)->postJson('/api/orders', $payload)
            ->assertStatus(422)
            ->assertJsonPath('code', 42230);
        $this->assertDatabaseCount('orders', 1);
        $this->assertSame(8, $sku->fresh()->stock);
    }

    public function test_coupon_rejects_threshold_foreign_owner_or_expired_coupon_without_stock_change(): void
    {
        $this->travelTo('2026-12-16 09:00:00');
        $user = User::factory()->create();
        [$store, $sku] = $this->makeCatalog();
        $thresholdCoupon = Coupon::factory()->for($store)->create(['min_order_amount' => 4000]);
        $thresholdCoupon = $this->grant($thresholdCoupon, $user);

        $this->apiActingAs($user)->postJson('/api/orders', $this->orderPayload($store, $sku, $thresholdCoupon, 'coupon-threshold-0001'))
            ->assertStatus(422)
            ->assertJsonPath('code', 42231);
        $this->assertSame(UserCoupon::STATUS_UNUSED, $thresholdCoupon->fresh()->status);
        $this->assertSame(10, $sku->fresh()->stock);
        $this->assertDatabaseCount('orders', 0);

        $otherUser = User::factory()->create();
        $foreignCoupon = Coupon::factory()->for($store)->create(['min_order_amount' => 0]);
        $foreignGrant = UserCoupon::factory()->create([
            'coupon_id' => $foreignCoupon->getKey(),
            'store_id' => $store->getKey(),
            'user_id' => $otherUser->getKey(),
        ]);
        $this->apiActingAs($user)->postJson('/api/orders', $this->orderPayload($store, $sku, $foreignGrant, 'coupon-foreign-0001'))
            ->assertStatus(422)
            ->assertJsonPath('code', 42230);
        $this->assertSame(UserCoupon::STATUS_UNUSED, $foreignGrant->fresh()->status);

        $expiredCoupon = Coupon::factory()->for($store)->create([
            'min_order_amount' => 0,
            'starts_at' => now()->subDays(3),
            'ends_at' => now()->subMinute(),
        ]);
        $expiredGrant = $this->grant($expiredCoupon, $user);
        $this->apiActingAs($user)->postJson('/api/orders', $this->orderPayload($store, $sku, $expiredGrant, 'coupon-expired-0001'))
            ->assertStatus(422)
            ->assertJsonPath('code', 42230);
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(10, $sku->fresh()->stock);
    }

    public function test_cancelling_or_expiring_unpaid_order_restores_coupon_for_reuse(): void
    {
        $this->travelTo('2026-12-16 09:00:00');
        $user = User::factory()->create();
        [$store, $sku] = $this->makeCatalog();
        $coupon = Coupon::factory()->for($store)->create(['amount' => 500, 'min_order_amount' => 2000]);
        $userCoupon = $this->grant($coupon, $user);
        $firstResponse = $this->apiActingAs($user)->postJson('/api/orders', $this->orderPayload($store, $sku, $userCoupon, 'coupon-cancel-0001'))
            ->assertCreated();
        $firstOrder = Order::query()->where('order_no', $firstResponse->json('data.order_no'))->firstOrFail();

        $this->apiActingAs($user)->postJson("/api/orders/{$firstOrder->order_no}/cancel")->assertOk();
        $this->assertSame(OrderStatus::Closed, $firstOrder->fresh()->status);
        $this->assertSame(UserCoupon::STATUS_UNUSED, $userCoupon->fresh()->status);
        $this->assertNull($userCoupon->fresh()->order_id);
        $this->assertNull($userCoupon->fresh()->used_at);
        $this->assertSame(10, $sku->fresh()->stock);

        $secondResponse = $this->apiActingAs($user)->postJson('/api/orders', $this->orderPayload($store, $sku, $userCoupon, 'coupon-cancel-0002'))
            ->assertCreated()
            ->assertJsonPath('data.discount_amount', 500)
            ->assertJsonPath('data.pay_amount', 3100);
        $secondOrder = Order::query()->where('order_no', $secondResponse->json('data.order_no'))->firstOrFail();
        $this->assertSame(UserCoupon::STATUS_USED, $userCoupon->fresh()->status);
        $this->assertSame($secondOrder->getKey(), $userCoupon->fresh()->order_id);

        $this->travelTo('2026-12-16 09:16:00');
        $result = $this->app->make(OrderExpiryService::class)->closeExpired();
        $this->assertSame(1, $result['closed']);
        $this->assertSame(OrderStatus::Closed, $secondOrder->fresh()->status);
        $this->assertSame(UserCoupon::STATUS_UNUSED, $userCoupon->fresh()->status);
        $this->assertNull($userCoupon->fresh()->order_id);
        $this->assertSame(10, $sku->fresh()->stock);
    }

    public function test_successful_refund_restores_coupon(): void
    {
        $user = User::factory()->create();
        $store = Store::factory()->create();
        $coupon = Coupon::factory()->for($store)->create(['amount' => 500]);
        $order = Order::factory()->for($store)->for($user)->create([
            'status' => OrderStatus::Refunding,
            'total_amount' => 3600,
            'discount_amount' => 500,
            'pay_amount' => 3100,
            'paid_amount' => 3100,
            'coupon_id' => $coupon->getKey(),
            'version' => 1,
        ]);
        $userCoupon = UserCoupon::factory()->create([
            'coupon_id' => $coupon->getKey(),
            'store_id' => $store->getKey(),
            'user_id' => $user->getKey(),
            'status' => UserCoupon::STATUS_USED,
            'order_id' => $order->getKey(),
            'used_at' => now(),
        ]);
        $order->forceFill(['user_coupon_id' => $userCoupon->getKey()])->save();
        PaymentTransaction::factory()->create([
            'store_id' => $store->getKey(),
            'order_id' => $order->getKey(),
            'order_no' => $order->order_no,
            'out_trade_no' => $order->order_no,
            'transaction_id' => 'wx-pay-coupon',
            'channel' => 'wechat',
            'type' => PaymentTransaction::TYPE_PAYMENT,
            'amount' => 3100,
            'status' => PaymentTransaction::STATUS_SUCCESS,
        ]);
        PaymentTransaction::factory()->create([
            'store_id' => $store->getKey(),
            'order_id' => $order->getKey(),
            'order_no' => $order->order_no,
            'out_trade_no' => 'RF'.$order->order_no,
            'channel' => 'wechat',
            'type' => PaymentTransaction::TYPE_REFUND,
            'amount' => 3100,
            'status' => PaymentTransaction::STATUS_PENDING,
            'raw_notify' => ['previous_status' => OrderStatus::Paid->value],
        ]);

        $this->app->make(PaymentService::class)->applyRefundResource([
            'out_refund_no' => 'RF'.$order->order_no,
            'out_trade_no' => $order->order_no,
            'refund_id' => 'wx-refund-coupon-001',
            'refund_status' => 'SUCCESS',
            'amount' => ['refund' => 3100, 'total' => 3100],
        ]);

        $this->assertSame(OrderStatus::Refunded, $order->fresh()->status);
        $this->assertSame(3100, $order->fresh()->refund_amount);
        $this->assertSame(UserCoupon::STATUS_UNUSED, $userCoupon->fresh()->status);
        $this->assertNull($userCoupon->fresh()->order_id);
        $this->assertNull($userCoupon->fresh()->used_at);
    }

    private function grant(Coupon $coupon, User $user): UserCoupon
    {
        return UserCoupon::factory()->create([
            'coupon_id' => $coupon->getKey(),
            'store_id' => $coupon->store_id,
            'user_id' => $user->getKey(),
            'status' => UserCoupon::STATUS_UNUSED,
        ]);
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
    private function orderPayload(Store $store, DishSku $sku, UserCoupon $userCoupon, string $clientToken): array
    {
        return [
            'store_id' => $store->getKey(),
            'order_type' => 2,
            'client_token' => $clientToken,
            'user_coupon_id' => $userCoupon->getKey(),
            'items' => [['sku_id' => $sku->getKey(), 'quantity' => 2]],
        ];
    }
}
