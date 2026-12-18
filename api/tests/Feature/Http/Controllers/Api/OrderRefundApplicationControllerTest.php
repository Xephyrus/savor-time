<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\ErrorCode;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderRefundApplication;
use App\Models\PaymentTransaction;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class OrderRefundApplicationControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_customer_can_submit_and_read_refund_application_once_per_open_request(): void
    {
        $this->travelTo('2026-12-18 18:30:00');
        $customer = User::factory()->create();
        $other = User::factory()->create();
        $store = Store::factory()->create();
        $order = $this->makeOrder($store, $customer, OrderStatus::Paid);

        $this->postJson("/api/orders/{$order->order_no}/refund-application", [
            'reason' => '临时有事',
        ])->assertUnauthorized();
        $this->apiActingAs($other)->postJson("/api/orders/{$order->order_no}/refund-application", [
            'reason' => '不是自己的订单',
        ])->assertNotFound()->assertJsonPath('code', ErrorCode::NotFound->value);
        $this->apiActingAs($customer)->postJson("/api/orders/{$order->order_no}/refund-application", [
            'reason' => '  ',
        ])->assertUnprocessable()->assertJsonStructure(['data' => ['errors' => ['reason']]]);

        $this->apiActingAs($customer)->postJson("/api/orders/{$order->order_no}/refund-application", [
            'reason' => '  临时有事，麻烦退款  ',
        ])->assertCreated()
            ->assertJsonPath('data.order_no', $order->order_no)
            ->assertJsonPath('data.reason', '临时有事，麻烦退款')
            ->assertJsonPath('data.status', OrderRefundApplication::STATUS_PENDING)
            ->assertJsonPath('data.status_label', '待处理')
            ->assertJsonPath('data.review_note', null);
        $this->assertDatabaseHas('order_refund_applications', [
            'store_id' => $store->getKey(),
            'order_id' => $order->getKey(),
            'user_id' => $customer->getKey(),
            'reason' => '临时有事，麻烦退款',
            'status' => OrderRefundApplication::STATUS_PENDING,
        ]);
        $application = OrderRefundApplication::query()->firstOrFail();

        $this->apiActingAs($customer)->getJson("/api/orders/{$order->order_no}/refund-application")
            ->assertOk()
            ->assertJsonPath('data.id', $application->getKey())
            ->assertJsonPath('data.status', OrderRefundApplication::STATUS_PENDING);
        $this->apiActingAs($other)->getJson("/api/orders/{$order->order_no}/refund-application")
            ->assertNotFound();
        $this->apiActingAs($customer)->postJson("/api/orders/{$order->order_no}/refund-application", [
            'reason' => '重复申请',
        ])->assertStatus(409)->assertJsonPath('code', ErrorCode::RefundApplicationExists->value);
        $this->assertDatabaseCount('order_refund_applications', 1);
    }

    public function test_refund_application_rejects_unrefundable_order_statuses_and_allows_reapply_after_rejection(): void
    {
        $customer = User::factory()->create();
        $store = Store::factory()->create();
        $paid = $this->makeOrder($store, $customer, OrderStatus::Paid);
        $waitPay = $this->makeOrder($store, $customer, OrderStatus::WaitPay, false);
        $completed = $this->makeOrder($store, $customer, OrderStatus::Completed);

        foreach ([$waitPay, $completed] as $order) {
            $this->apiActingAs($customer)->postJson("/api/orders/{$order->order_no}/refund-application", [
                'reason' => '测试退款',
            ])->assertStatus(409)->assertJsonPath('code', ErrorCode::OrderNotRefundable->value);
        }
        $this->assertDatabaseCount('order_refund_applications', 0);

        $this->apiActingAs($customer)->postJson("/api/orders/{$paid->order_no}/refund-application", [
            'reason' => '第一次申请',
        ])->assertCreated();
        OrderRefundApplication::query()->update([
            'status' => OrderRefundApplication::STATUS_REJECTED,
            'review_note' => '请到店沟通',
        ]);
        $this->apiActingAs($customer)->postJson("/api/orders/{$paid->order_no}/refund-application", [
            'reason' => '再次申请',
        ])->assertCreated()
            ->assertJsonPath('data.reason', '再次申请')
            ->assertJsonPath('data.status', OrderRefundApplication::STATUS_PENDING);
        $this->assertDatabaseCount('order_refund_applications', 2);
    }

    private function makeOrder(
        Store $store,
        User $user,
        OrderStatus $status,
        bool $withPayment = true,
    ): Order {
        $paid = $status !== OrderStatus::WaitPay;
        $order = Order::factory()->for($store)->for($user)->create([
            'status' => $status,
            'total_amount' => 3600,
            'pay_amount' => 3600,
            'paid_amount' => $paid ? 3600 : 0,
            'paid_at' => $paid ? now() : null,
        ]);

        if ($withPayment) {
            PaymentTransaction::factory()->create([
                'store_id' => $store->getKey(),
                'order_id' => $order->getKey(),
                'order_no' => $order->order_no,
                'out_trade_no' => $order->order_no,
                'transaction_id' => 'wx-pay-refund-app-'.$order->getKey(),
                'channel' => 'wechat',
                'type' => PaymentTransaction::TYPE_PAYMENT,
                'amount' => 3600,
                'status' => PaymentTransaction::STATUS_SUCCESS,
            ]);
        }

        return $order;
    }
}
