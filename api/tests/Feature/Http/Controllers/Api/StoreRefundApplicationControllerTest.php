<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Contracts\PaymentGateway;
use App\Enums\ErrorCode;
use App\Enums\OrderStatus;
use App\Enums\StoreRole;
use App\Models\Order;
use App\Models\OrderRefundApplication;
use App\Models\PaymentTransaction;
use App\Models\Store;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Support\FakePaymentGateway;
use Tests\TestCase;

class StoreRefundApplicationControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_manager_can_list_and_approve_application_through_existing_refund_flow(): void
    {
        $this->travelTo('2026-12-18 18:30:00');
        $gateway = $this->fakeGateway();
        [$store, $manager] = $this->makeStaff(StoreRole::Manager);
        [$customer, $order, $application] = $this->makeApplication($store);
        [, $cashier] = $this->makeStaff(StoreRole::Cashier, $store);

        $this->apiActingAs($cashier)->getJson('/api/store/refund-applications?store_id='.$store->getKey())
            ->assertForbidden()
            ->assertJsonPath('code', 40300);
        $this->apiActingAs($manager)->getJson('/api/store/refund-applications?store_id='.$store->getKey())
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.id', $application->getKey())
            ->assertJsonPath('data.items.0.order_no', $order->order_no)
            ->assertJsonPath('data.items.0.user.id', $customer->getKey())
            ->assertJsonPath('data.items.0.reason', '临时有事，申请退款')
            ->assertJsonPath('data.items.0.status_label', '待处理')
            ->assertJsonPath('data.items.0.order.status', OrderStatus::Paid->value);
        $this->apiActingAs($manager)->getJson('/api/store/refund-applications?store_id='.$store->getKey().'&status=1')
            ->assertOk()
            ->assertJsonPath('data.total', 0);

        $this->apiActingAs($manager)->postJson("/api/store/refund-applications/{$application->getKey()}/approve")
            ->assertOk()
            ->assertJsonPath('data.application.status', OrderRefundApplication::STATUS_APPROVED)
            ->assertJsonPath('data.application.status_label', '已同意退款')
            ->assertJsonPath('data.application.reviewed_by.id', $manager->getKey())
            ->assertJsonPath('data.order.status', OrderStatus::Refunding->value)
            ->assertJsonPath('data.refund.status', PaymentTransaction::STATUS_PENDING)
            ->assertJsonPath('data.refund.amount', 3600);
        $this->assertDatabaseHas('order_refund_applications', [
            'id' => $application->getKey(),
            'status' => OrderRefundApplication::STATUS_APPROVED,
            'reviewed_by_user_id' => $manager->getKey(),
        ]);
        $this->assertDatabaseHas('orders', [
            'id' => $order->getKey(),
            'status' => OrderStatus::Refunding->value,
        ]);
        $this->assertDatabaseHas('payment_transactions', [
            'order_id' => $order->getKey(),
            'type' => PaymentTransaction::TYPE_REFUND,
            'out_trade_no' => 'RF'.$order->order_no,
            'status' => PaymentTransaction::STATUS_PENDING,
        ]);
        $this->assertCount(1, $gateway->refundRequests);
        $this->assertSame('临时有事，申请退款', $gateway->refundRequests[0]['reason']);

        $this->apiActingAs($manager)->postJson("/api/store/refund-applications/{$application->getKey()}/approve")
            ->assertStatus(400)
            ->assertJsonPath('code', ErrorCode::BadRequest->value);
        $this->assertCount(1, $gateway->refundRequests);
        $this->apiActingAs($customer)->getJson("/api/orders/{$order->order_no}/refund-application")
            ->assertOk()
            ->assertJsonPath('data.status', OrderRefundApplication::STATUS_APPROVED)
            ->assertJsonPath('data.review_note', '已同意退款');
    }

    public function test_manager_can_reject_and_cross_store_or_processed_requests_are_protected(): void
    {
        $gateway = $this->fakeGateway();
        [$store, $manager] = $this->makeStaff(StoreRole::Manager);
        [$customer, $order, $application] = $this->makeApplication($store);
        $otherStore = Store::factory()->create();
        $otherOwner = User::factory()->create();
        StoreUser::factory()->for($otherStore)->for($otherOwner)->create(['role' => StoreRole::Owner]);

        $this->apiActingAs($otherOwner)->getJson('/api/store/refund-applications?store_id='.$store->getKey())
            ->assertNotFound();
        $this->apiActingAs($otherOwner)->postJson("/api/store/refund-applications/{$application->getKey()}/approve")
            ->assertNotFound()->assertJsonPath('code', ErrorCode::NotFound->value);
        $this->apiActingAs($manager)->postJson("/api/store/refund-applications/{$application->getKey()}/reject", [
            'note' => '',
        ])->assertUnprocessable()->assertJsonStructure(['data' => ['errors' => ['note']]]);

        $this->apiActingAs($manager)->postJson("/api/store/refund-applications/{$application->getKey()}/reject", [
            'note' => '  已出餐，不符合退款条件  ',
        ])->assertOk()
            ->assertJsonPath('data.status', OrderRefundApplication::STATUS_REJECTED)
            ->assertJsonPath('data.status_label', '已拒绝')
            ->assertJsonPath('data.review_note', '已出餐，不符合退款条件')
            ->assertJsonPath('data.reviewed_by.id', $manager->getKey());
        $this->assertDatabaseHas('order_refund_applications', [
            'id' => $application->getKey(),
            'status' => OrderRefundApplication::STATUS_REJECTED,
            'review_note' => '已出餐，不符合退款条件',
        ]);
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertSame(0, PaymentTransaction::query()->where('order_id', $order->getKey())->where('type', PaymentTransaction::TYPE_REFUND)->count());
        $this->assertCount(0, $gateway->refundRequests);
        $this->apiActingAs($manager)->postJson("/api/store/refund-applications/{$application->getKey()}/approve")
            ->assertStatus(400)
            ->assertJsonPath('code', ErrorCode::BadRequest->value);
        $this->apiActingAs($manager)->postJson("/api/store/refund-applications/{$application->getKey()}/reject", [
            'note' => '再次拒绝',
        ])->assertStatus(400);
        $this->apiActingAs($customer)->getJson("/api/orders/{$order->order_no}/refund-application")
            ->assertOk()
            ->assertJsonPath('data.status', OrderRefundApplication::STATUS_REJECTED)
            ->assertJsonPath('data.review_note', '已出餐，不符合退款条件');
    }

    private function fakeGateway(): FakePaymentGateway
    {
        $gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $gateway);

        return $gateway;
    }

    /**
     * @return array{0: User, 1: Order, 2: OrderRefundApplication}
     */
    private function makeApplication(Store $store): array
    {
        $customer = User::factory()->create();
        $order = Order::factory()->for($store)->for($customer)->create([
            'status' => OrderStatus::Paid,
            'total_amount' => 3600,
            'pay_amount' => 3600,
            'paid_amount' => 3600,
            'paid_at' => now(),
        ]);
        PaymentTransaction::factory()->create([
            'store_id' => $store->getKey(),
            'order_id' => $order->getKey(),
            'order_no' => $order->order_no,
            'out_trade_no' => $order->order_no,
            'transaction_id' => 'wx-pay-refund-application',
            'channel' => 'wechat',
            'type' => PaymentTransaction::TYPE_PAYMENT,
            'amount' => 3600,
            'status' => PaymentTransaction::STATUS_SUCCESS,
        ]);
        $application = OrderRefundApplication::factory()->create([
            'store_id' => $store->getKey(),
            'order_id' => $order->getKey(),
            'user_id' => $customer->getKey(),
            'reason' => '临时有事，申请退款',
            'status' => OrderRefundApplication::STATUS_PENDING,
        ]);

        return [$customer, $order, $application];
    }

    /**
     * @return array{0: Store, 1: User}
     */
    private function makeStaff(StoreRole $role, ?Store $store = null): array
    {
        $store ??= Store::factory()->create();
        $user = User::factory()->create();
        StoreUser::factory()->for($store)->for($user)->create(['role' => $role]);

        return [$store, $user];
    }
}
