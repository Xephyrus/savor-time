<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Orders;

use App\Contracts\PaymentGateway;
use App\Enums\ErrorCode;
use App\Enums\OrderStatus;
use App\Enums\TableStatus;
use App\Exceptions\BizException;
use App\Models\Category;
use App\Models\DiningTable;
use App\Models\Dish;
use App\Models\DishSku;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\PrintJob;
use App\Models\Store;
use App\Models\User;
use App\Services\Orders\OrderExpiryService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Support\FakePaymentGateway;
use Tests\TestCase;

class OrderExpiryServiceTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_closes_expired_order_without_payment_transaction_and_restores_resources(): void
    {
        $this->travelTo('2026-12-16 09:00:00');
        $gateway = $this->fakeGateway();
        [, $table, $sku, $order] = $this->createReservedOrder();
        $this->travelTo('2026-12-16 09:16:00');

        $result = $this->app->make(OrderExpiryService::class)->closeExpired();

        $this->assertSame(['closed' => 1, 'paid' => 0, 'skipped' => 0], $result);
        $this->assertDatabaseHas('orders', [
            'id' => $order->getKey(),
            'status' => OrderStatus::Closed->value,
            'version' => 1,
        ]);
        $this->assertSame(10, $sku->fresh()->stock);
        $table->refresh();
        $this->assertSame(TableStatus::Free, $table->status);
        $this->assertNull($table->current_order_id);
        $this->assertSame([], $gateway->queries);
    }

    public function test_closes_expired_order_when_wechat_reports_notpay(): void
    {
        $this->travelTo('2026-12-16 09:00:00');
        $gateway = $this->fakeGateway();
        [, $table, $sku, $order] = $this->createReservedOrder();
        $this->apiActingAs($order->user()->firstOrFail())
            ->postJson("/api/orders/{$order->order_no}/pay")
            ->assertOk();
        $this->travelTo('2026-12-16 09:16:00');
        $gateway->queryResponses[$order->order_no] = [
            'trade_state' => 'NOTPAY',
            'out_trade_no' => $order->order_no,
        ];

        $result = $this->app->make(OrderExpiryService::class)->closeExpired();

        $this->assertSame(['closed' => 1, 'paid' => 0, 'skipped' => 0], $result);
        $this->assertSame(OrderStatus::Closed, $order->fresh()->status);
        $this->assertSame(PaymentTransaction::STATUS_FAILED, PaymentTransaction::query()->firstOrFail()->status);
        $this->assertSame(10, $sku->fresh()->stock);
        $this->assertSame(TableStatus::Free, $table->fresh()->status);
        $this->assertSame([$order->order_no], $gateway->queries);
    }

    public function test_marks_order_paid_when_wechat_reports_success_instead_of_closing(): void
    {
        $this->travelTo('2026-12-16 09:00:00');
        $gateway = $this->fakeGateway();
        [, $table, $sku, $order] = $this->createReservedOrder();
        $this->apiActingAs($order->user()->firstOrFail())
            ->postJson("/api/orders/{$order->order_no}/pay")
            ->assertOk();
        $this->travelTo('2026-12-16 09:16:00');
        $gateway->queryResponses[$order->order_no] = [
            'appid' => 'wx-test-appid',
            'mchid' => 'mch-test-001',
            'out_trade_no' => $order->order_no,
            'transaction_id' => 'wx-txn-expiry-001',
            'trade_state' => 'SUCCESS',
            'amount' => ['total' => 3600, 'currency' => 'CNY'],
            'success_time' => '2026-12-16T09:15:00+08:00',
        ];

        $result = $this->app->make(OrderExpiryService::class)->closeExpired();

        $this->assertSame(['closed' => 0, 'paid' => 1, 'skipped' => 0], $result);
        $this->assertDatabaseHas('orders', [
            'id' => $order->getKey(),
            'status' => OrderStatus::Paid->value,
            'paid_amount' => 3600,
            'pay_trade_no' => 'wx-txn-expiry-001',
        ]);
        $this->assertSame(PaymentTransaction::STATUS_SUCCESS, PaymentTransaction::query()->firstOrFail()->status);
        $this->assertSame(2, PrintJob::query()->where('order_id', $order->getKey())->count());
        $this->assertSame(8, $sku->fresh()->stock);
        $this->assertSame(TableStatus::Occupied, $table->fresh()->status);
    }

    public function test_skips_expiry_when_payment_status_cannot_be_verified(): void
    {
        $this->travelTo('2026-12-16 09:00:00');
        $gateway = $this->fakeGateway();
        [, $table, $sku, $order] = $this->createReservedOrder();
        $this->apiActingAs($order->user()->firstOrFail())
            ->postJson("/api/orders/{$order->order_no}/pay")
            ->assertOk();
        $this->travelTo('2026-12-16 09:16:00');
        $gateway->queryFailures[$order->order_no] = new BizException(ErrorCode::WechatPayNotConfigured);

        $result = $this->app->make(OrderExpiryService::class)->closeExpired();

        $this->assertSame(['closed' => 0, 'paid' => 0, 'skipped' => 1], $result);
        $this->assertSame(OrderStatus::WaitPay, $order->fresh()->status);
        $this->assertSame(PaymentTransaction::STATUS_PENDING, PaymentTransaction::query()->firstOrFail()->status);
        $this->assertSame(8, $sku->fresh()->stock);
        $this->assertSame(TableStatus::Occupied, $table->fresh()->status);
    }

    public function test_closes_expired_order_when_payment_attempt_failed_before_reaching_wechat(): void
    {
        $this->travelTo('2026-12-16 09:00:00');
        $gateway = $this->fakeGateway();
        [, $table, $sku, $order] = $this->createReservedOrder();
        PaymentTransaction::query()->create([
            'store_id' => $order->store_id,
            'order_id' => $order->getKey(),
            'order_no' => $order->order_no,
            'out_trade_no' => $order->order_no,
            'channel' => 'wechat',
            'type' => PaymentTransaction::TYPE_PAYMENT,
            'amount' => $order->pay_amount,
            'status' => PaymentTransaction::STATUS_FAILED,
        ]);
        $this->travelTo('2026-12-16 09:16:00');

        $result = $this->app->make(OrderExpiryService::class)->closeExpired();

        $this->assertSame(['closed' => 1, 'paid' => 0, 'skipped' => 0], $result);
        $this->assertSame(OrderStatus::Closed, $order->fresh()->status);
        $this->assertSame(10, $sku->fresh()->stock);
        $this->assertSame(TableStatus::Free, $table->fresh()->status);
        $this->assertSame([], $gateway->queries);
    }

    public function test_does_not_close_an_order_before_payment_timeout(): void
    {
        $this->travelTo('2026-12-16 09:00:00');
        $this->fakeGateway();
        [, , , $order] = $this->createReservedOrder();
        $this->travelTo('2026-12-16 09:10:00');

        $result = $this->app->make(OrderExpiryService::class)->closeExpired();

        $this->assertSame(['closed' => 0, 'paid' => 0, 'skipped' => 0], $result);
        $this->assertSame(OrderStatus::WaitPay, $order->fresh()->status);
    }

    private function fakeGateway(): FakePaymentGateway
    {
        config([
            'services.wechat.mini_app_id' => 'wx-test-appid',
            'services.wechat.pay.mch_id' => 'mch-test-001',
        ]);
        $gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $gateway);

        return $gateway;
    }

    /**
     * @return array{0: User, 1: DiningTable, 2: DishSku, 3: Order}
     */
    private function createReservedOrder(): array
    {
        $user = User::factory()->create(['openid' => 'openid-expiry-001']);
        $store = Store::factory()->create();
        $table = DiningTable::factory()->for($store)->create(['table_no' => 'A01']);
        $category = Category::factory()->for($store)->create();
        $dish = Dish::factory()->for($store)->for($category)->create([
            'name' => '招牌牛肉饭',
            'price' => 1800,
        ]);
        $sku = DishSku::factory()->for($store)->for($dish)->create([
            'spec_name' => '大份',
            'price' => 1800,
            'stock' => 10,
        ]);
        $response = $this->apiActingAs($user)->postJson('/api/orders', [
            'store_id' => $store->getKey(),
            'order_type' => 1,
            'table_id' => $table->getKey(),
            'client_token' => 'expiry-token-0001',
            'items' => [['sku_id' => $sku->getKey(), 'quantity' => 2]],
        ])->assertCreated();
        $order = Order::query()->where('order_no', $response->json('data.order_no'))->firstOrFail();

        return [$user, $table, $sku, $order];
    }
}
