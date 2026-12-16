<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Contracts\PaymentGateway;
use App\Enums\OrderStatus;
use App\Enums\StoreRole;
use App\Enums\TableStatus;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\Store;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Support\FakePaymentGateway;
use Tests\TestCase;

class StoreRefundControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_manager_can_request_full_refund_and_success_notification_completes_it_idempotently(): void
    {
        config(['services.wechat.pay.mch_id' => 'mch-test-001']);
        $gateway = $this->fakeGateway();
        [$store, $manager] = $this->makeStaff(StoreRole::Manager);
        $table = DiningTable::factory()->for($store)->create(['status' => TableStatus::Occupied]);
        $order = $this->makeOrder($store, OrderStatus::Paid, $table);

        $this->apiActingAs($manager)->postJson("/api/store/orders/{$order->order_no}/refund", [
            'reason' => '顾客临时有事',
        ])
            ->assertOk()
            ->assertJsonPath('data.order.status', OrderStatus::Refunding->value)
            ->assertJsonPath('data.order.version', 1)
            ->assertJsonPath('data.refund.status', PaymentTransaction::STATUS_PENDING)
            ->assertJsonPath('data.refund.amount', 3600)
            ->assertJsonPath('data.refund.out_refund_no', 'RF'.$order->order_no);
        $this->assertDatabaseHas('orders', ['id' => $order->getKey(), 'status' => OrderStatus::Refunding->value, 'refund_amount' => 0]);
        $this->assertDatabaseHas('payment_transactions', [
            'order_id' => $order->getKey(),
            'type' => PaymentTransaction::TYPE_REFUND,
            'out_trade_no' => 'RF'.$order->order_no,
            'amount' => 3600,
            'status' => PaymentTransaction::STATUS_PENDING,
        ]);
        $refund = PaymentTransaction::query()->where('type', PaymentTransaction::TYPE_REFUND)->firstOrFail();
        $this->assertSame('wx-refund-'.$refund->getKey(), $refund->transaction_id);
        $this->assertCount(1, $gateway->refundRequests);
        $this->assertSame('顾客临时有事', $gateway->refundRequests[0]['reason']);
        $this->assertSame(TableStatus::Occupied, $table->fresh()->status);

        $this->apiActingAs($manager)->postJson("/api/store/orders/{$order->order_no}/refund")->assertOk();
        $this->assertDatabaseCount('payment_transactions', 2);
        $this->assertSame(1, $order->fresh()->version);
        $this->assertCount(2, $gateway->refundRequests);

        $gateway->notification = [
            'event_type' => 'REFUND.SUCCESS',
            'resource' => $this->refundResource($order, 'SUCCESS'),
        ];
        $this->postJson('/api/pay/notify', ['opaque' => 'signed-refund'])
            ->assertOk()
            ->assertJsonPath('code', 'SUCCESS');
        $this->assertDatabaseHas('orders', [
            'id' => $order->getKey(),
            'status' => OrderStatus::Refunded->value,
            'refund_amount' => 3600,
            'version' => 2,
        ]);
        $refund = PaymentTransaction::query()->where('type', PaymentTransaction::TYPE_REFUND)->firstOrFail();
        $this->assertSame(PaymentTransaction::STATUS_SUCCESS, $refund->status);
        $this->assertSame('wx-refund-001', $refund->transaction_id);
        $table->refresh();
        $this->assertSame(TableStatus::NeedsCleaning, $table->status);
        $this->assertNull($table->current_order_id);

        $this->postJson('/api/pay/notify', ['opaque' => 'signed-refund'])->assertOk();
        $this->assertSame(2, $order->fresh()->version);
        $this->apiActingAs($manager)->postJson("/api/store/orders/{$order->order_no}/refund")
            ->assertStatus(409)
            ->assertJsonPath('code', 40980);
    }

    public function test_refund_requires_permission_and_refundable_status(): void
    {
        $gateway = $this->fakeGateway();
        [$store, $manager] = $this->makeStaff(StoreRole::Manager);
        $cashier = User::factory()->create();
        StoreUser::factory()->for($store)->for($cashier)->create(['role' => StoreRole::Cashier]);
        $paid = $this->makeOrder($store, OrderStatus::Paid);
        $waitPay = Order::factory()->for($store)->for(User::factory())->create(['status' => OrderStatus::WaitPay]);
        $completed = $this->makeOrder($store, OrderStatus::Completed);

        $this->apiActingAs($cashier)->postJson("/api/store/orders/{$paid->order_no}/refund")
            ->assertForbidden()
            ->assertJsonPath('code', 40300);
        $this->apiActingAs($manager)->postJson("/api/store/orders/{$waitPay->order_no}/refund")
            ->assertStatus(409)
            ->assertJsonPath('code', 40980);
        $this->apiActingAs($manager)->postJson("/api/store/orders/{$completed->order_no}/refund")
            ->assertStatus(409)
            ->assertJsonPath('code', 40980);
        $this->assertSame(OrderStatus::Paid, $paid->fresh()->status);
        $this->assertCount(0, $gateway->refundRequests);

        $this->apiActingAs($manager)->postJson("/api/store/orders/{$paid->order_no}/refund")
            ->assertOk();
        $this->assertSame(OrderStatus::Refunding, $paid->fresh()->status);
        $this->assertDatabaseHas('payment_transactions', ['order_id' => $paid->getKey(), 'type' => PaymentTransaction::TYPE_REFUND]);
    }

    public function test_refund_is_rejected_before_mutation_when_wechat_pay_is_not_configured(): void
    {
        $gateway = $this->fakeGateway();
        $gateway->configured = false;
        [$store, $manager] = $this->makeStaff(StoreRole::Manager);
        $order = $this->makeOrder($store, OrderStatus::Paid);

        $this->apiActingAs($manager)->postJson("/api/store/orders/{$order->order_no}/refund")
            ->assertStatus(503)
            ->assertJsonPath('code', 50330);

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertDatabaseMissing('payment_transactions', ['order_id' => $order->getKey(), 'type' => PaymentTransaction::TYPE_REFUND]);
        $this->assertCount(0, $gateway->refundRequests);
    }

    public function test_failed_refund_notification_restores_previous_status_and_retry_is_allowed(): void
    {
        config(['services.wechat.pay.mch_id' => 'mch-test-001']);
        $gateway = $this->fakeGateway();
        [$store, $manager] = $this->makeStaff(StoreRole::Manager);
        $table = DiningTable::factory()->for($store)->create(['status' => TableStatus::Occupied]);
        $order = $this->makeOrder($store, OrderStatus::Preparing, $table, 'wx-paying');
        $this->apiActingAs($manager)->postJson("/api/store/orders/{$order->order_no}/refund")->assertOk();
        $gateway->notification = [
            'event_type' => 'REFUND.CLOSED',
            'resource' => $this->refundResource($order, 'CLOSED'),
        ];

        $this->postJson('/api/pay/notify', ['opaque' => 'signed-refund'])->assertOk();

        $this->assertSame(OrderStatus::Preparing, $order->fresh()->status);
        $this->assertSame(TableStatus::Occupied, $table->fresh()->status);
        $refund = PaymentTransaction::query()->where('type', PaymentTransaction::TYPE_REFUND)->firstOrFail();
        $this->assertSame(PaymentTransaction::STATUS_FAILED, $refund->status);
        $this->assertSame(OrderStatus::Preparing->value, $refund->raw_notify['previous_status']);

        $this->apiActingAs($manager)->postJson("/api/store/orders/{$order->order_no}/refund", ['reason' => '重新发起'])->assertOk();
        $this->assertSame(OrderStatus::Refunding, $order->fresh()->status);
        $this->assertSame(PaymentTransaction::STATUS_PENDING, $refund->fresh()->status);
        $this->assertCount(2, $gateway->refundRequests);
        $this->assertDatabaseCount('payment_transactions', 2);
    }

    public function test_refund_notification_with_wrong_amount_or_order_is_rejected(): void
    {
        config(['services.wechat.pay.mch_id' => 'mch-test-001']);
        $gateway = $this->fakeGateway();
        [$store, $manager] = $this->makeStaff(StoreRole::Manager);
        $order = $this->makeOrder($store, OrderStatus::Paid);
        $this->apiActingAs($manager)->postJson("/api/store/orders/{$order->order_no}/refund")->assertOk();
        $resource = $this->refundResource($order, 'SUCCESS');
        $resource['amount']['refund'] = 100;
        $gateway->notification = ['event_type' => 'REFUND.SUCCESS', 'resource' => $resource];

        $this->postJson('/api/pay/notify', ['opaque' => 'signed-refund'])
            ->assertStatus(400)
            ->assertJsonPath('code', 40030);

        $this->assertSame(OrderStatus::Refunding, $order->fresh()->status);
        $this->assertDatabaseHas('payment_transactions', [
            'order_id' => $order->getKey(),
            'type' => PaymentTransaction::TYPE_REFUND,
            'status' => PaymentTransaction::STATUS_PENDING,
        ]);
    }

    private function fakeGateway(): FakePaymentGateway
    {
        $gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $gateway);

        return $gateway;
    }

    /**
     * @return array{0: Store, 1: User}
     */
    private function makeStaff(StoreRole $role): array
    {
        $store = Store::factory()->create();
        $user = User::factory()->create();
        StoreUser::factory()->for($store)->for($user)->create(['role' => $role]);

        return [$store, $user];
    }

    private function makeOrder(
        Store $store,
        OrderStatus $status,
        ?DiningTable $table = null,
        string $transactionId = 'wx-pay-001',
    ): Order {
        $order = Order::factory()->for($store)->for(User::factory())->create([
            'status' => $status,
            'total_amount' => 3600,
            'pay_amount' => 3600,
            'paid_amount' => 3600,
            'paid_at' => now(),
            'table_id' => $table?->getKey(),
        ]);
        $table?->forceFill([
            'status' => TableStatus::Occupied,
            'current_order_id' => $order->getKey(),
        ])->save();
        PaymentTransaction::factory()->create([
            'store_id' => $store->getKey(),
            'order_id' => $order->getKey(),
            'order_no' => $order->order_no,
            'out_trade_no' => $order->order_no,
            'transaction_id' => $transactionId,
            'channel' => 'wechat',
            'type' => PaymentTransaction::TYPE_PAYMENT,
            'amount' => 3600,
            'status' => PaymentTransaction::STATUS_SUCCESS,
        ]);

        return $order;
    }

    /**
     * @return array<string, mixed>
     */
    private function refundResource(Order $order, string $status): array
    {
        return [
            'mchid' => 'mch-test-001',
            'out_trade_no' => $order->order_no,
            'transaction_id' => 'wx-pay-001',
            'out_refund_no' => 'RF'.$order->order_no,
            'refund_id' => 'wx-refund-001',
            'refund_status' => $status,
            'amount' => ['refund' => 3600, 'total' => 3600, 'payer_total' => 3600, 'payer_refund' => 3600],
            'success_time' => '2026-12-16T10:00:00+08:00',
        ];
    }
}
