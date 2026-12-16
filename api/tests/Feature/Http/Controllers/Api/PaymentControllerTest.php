<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Contracts\PaymentGateway;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\PrintJob;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Support\FakePaymentGateway;
use Tests\TestCase;

class PaymentControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_customer_can_initiate_payment_and_pending_transaction_is_reused(): void
    {
        $this->configureWechat();
        $gateway = $this->fakeGateway();
        $user = User::factory()->create(['openid' => 'openid-test-001']);
        $order = $this->makeOrder($user);

        $this->apiActingAs($user)->postJson("/api/orders/{$order->order_no}/pay")
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.order_no', $order->order_no)
            ->assertJsonPath('data.out_trade_no', $order->order_no)
            ->assertJsonPath('data.pay_amount', 1800)
            ->assertJsonPath('data.payment.appId', 'wx-test-appid')
            ->assertJsonPath('data.payment.package', 'prepay_id=wx-prepay-test-001')
            ->assertJsonPath('data.payment.signType', 'RSA');

        $this->assertDatabaseHas('payment_transactions', [
            'out_trade_no' => $order->order_no,
            'order_id' => $order->getKey(),
            'order_no' => $order->order_no,
            'store_id' => $order->store_id,
            'amount' => 1800,
            'status' => PaymentTransaction::STATUS_PENDING,
            'type' => PaymentTransaction::TYPE_PAYMENT,
            'channel' => 'wechat',
        ]);
        $this->assertCount(1, $gateway->createdPayments);

        $this->apiActingAs($user)->postJson("/api/orders/{$order->order_no}/pay")->assertOk();
        $this->assertDatabaseCount('payment_transactions', 1);
        $this->assertCount(2, $gateway->createdPayments);
    }

    public function test_cannot_pay_a_closed_or_expired_order(): void
    {
        $this->configureWechat();
        $gateway = $this->fakeGateway();
        $user = User::factory()->create(['openid' => 'openid-test-001']);
        $closed = $this->makeOrder($user, ['status' => OrderStatus::Closed]);
        $expired = $this->makeOrder($user, ['expire_at' => now()->subMinute()]);

        $this->apiActingAs($user)->postJson("/api/orders/{$closed->order_no}/pay")
            ->assertStatus(409)
            ->assertJsonPath('code', 40960);
        $this->apiActingAs($user)->postJson("/api/orders/{$expired->order_no}/pay")
            ->assertStatus(409)
            ->assertJsonPath('code', 40961);
        $this->assertCount(0, $gateway->createdPayments);
        $this->assertDatabaseCount('payment_transactions', 0);
    }

    public function test_customer_cannot_pay_another_users_order(): void
    {
        $this->configureWechat();
        $this->fakeGateway();
        $owner = User::factory()->create(['openid' => 'openid-owner']);
        $other = User::factory()->create(['openid' => 'openid-other']);
        $order = $this->makeOrder($owner);

        $this->apiActingAs($other)->postJson("/api/orders/{$order->order_no}/pay")
            ->assertNotFound()
            ->assertJsonPath('code', 40400);
    }

    public function test_payment_returns_50330_when_wechat_pay_is_not_configured(): void
    {
        config([
            'services.wechat.mini_app_id' => null,
            'services.wechat.pay.mch_id' => null,
            'services.wechat.pay.serial_no' => null,
            'services.wechat.pay.private_key_path' => null,
        ]);
        $user = User::factory()->create(['openid' => 'openid-test-001']);
        $order = $this->makeOrder($user);

        $this->apiActingAs($user)->postJson("/api/orders/{$order->order_no}/pay")
            ->assertStatus(503)
            ->assertJsonPath('code', 50330);
        $this->assertDatabaseHas('payment_transactions', [
            'order_id' => $order->getKey(),
            'status' => PaymentTransaction::STATUS_FAILED,
        ]);
    }

    public function test_signed_notification_marks_order_paid_and_enqueues_print_jobs_idempotently(): void
    {
        $this->configureWechat();
        $this->travelTo('2026-12-16 10:00:00');
        $gateway = $this->fakeGateway();
        $user = User::factory()->create(['openid' => 'openid-test-001']);
        $order = $this->makeOrder($user);
        $this->apiActingAs($user)->postJson("/api/orders/{$order->order_no}/pay")->assertOk();
        $gateway->notification = [
            'event_type' => 'TRANSACTION.SUCCESS',
            'resource' => $this->paymentResource($order, 1800),
        ];

        $this->postJson('/api/pay/notify', ['opaque' => 'signed-body'])
            ->assertOk()
            ->assertJson(['code' => 'SUCCESS', 'message' => '成功']);

        $this->assertDatabaseHas('orders', [
            'order_no' => $order->order_no,
            'status' => OrderStatus::Paid->value,
            'paid_amount' => 1800,
            'pay_trade_no' => 'wx-txn-001',
            'version' => 1,
        ]);
        $this->assertDatabaseHas('payment_transactions', [
            'out_trade_no' => $order->order_no,
            'status' => PaymentTransaction::STATUS_SUCCESS,
            'transaction_id' => 'wx-txn-001',
        ]);
        $this->assertSame(2, PrintJob::query()->where('order_id', $order->getKey())->count());
        $this->assertDatabaseHas('print_jobs', [
            'order_id' => $order->getKey(),
            'job_type' => PrintJob::TYPE_KITCHEN,
            'status' => PrintJob::STATUS_PENDING,
        ]);
        $this->assertDatabaseHas('print_jobs', [
            'order_id' => $order->getKey(),
            'job_type' => PrintJob::TYPE_FRONT,
            'status' => PrintJob::STATUS_PENDING,
        ]);

        $this->postJson('/api/pay/notify', ['opaque' => 'signed-body'])->assertOk();
        $this->assertDatabaseCount('print_jobs', 2);
        $this->assertSame(1, $order->fresh()->version);
    }

    public function test_notification_with_wrong_amount_is_rejected_and_not_applied(): void
    {
        $this->configureWechat();
        $gateway = $this->fakeGateway();
        $user = User::factory()->create(['openid' => 'openid-test-001']);
        $order = $this->makeOrder($user);
        $this->apiActingAs($user)->postJson("/api/orders/{$order->order_no}/pay")->assertOk();
        $gateway->notification = [
            'event_type' => 'TRANSACTION.SUCCESS',
            'resource' => $this->paymentResource($order, 1700),
        ];

        $this->postJson('/api/pay/notify', ['opaque' => 'signed-body'])
            ->assertStatus(400)
            ->assertJsonPath('code', 40030);

        $this->assertDatabaseHas('orders', [
            'order_no' => $order->order_no,
            'status' => OrderStatus::WaitPay->value,
            'version' => 0,
        ]);
        $this->assertDatabaseHas('payment_transactions', [
            'out_trade_no' => $order->order_no,
            'status' => PaymentTransaction::STATUS_PENDING,
        ]);
        $this->assertDatabaseCount('print_jobs', 0);
    }

    public function test_rejected_signature_returns_json_error(): void
    {
        $this->configureWechat();
        $gateway = $this->fakeGateway();
        $gateway->notification = null;

        $this->postJson('/api/pay/notify', ['opaque' => 'forged'])
            ->assertStatus(400)
            ->assertJsonPath('code', 40030)
            ->assertJsonPath('message', '支付通知校验失败');
    }

    private function configureWechat(): void
    {
        config([
            'services.wechat.mini_app_id' => 'wx-test-appid',
            'services.wechat.pay.mch_id' => 'mch-test-001',
        ]);
    }

    private function fakeGateway(): FakePaymentGateway
    {
        $gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $gateway);

        return $gateway;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeOrder(User $user, array $overrides = []): Order
    {
        $store = Store::factory()->create();

        return Order::factory()->for($user)->for($store)->create([
            'order_no' => 'SO'.now()->format('YmdHis').strtoupper(bin2hex(random_bytes(3))),
            'status' => OrderStatus::WaitPay,
            'total_amount' => 1800,
            'pay_amount' => 1800,
            'expire_at' => now()->addMinutes(15),
            ...$overrides,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentResource(Order $order, int $amount): array
    {
        return [
            'appid' => 'wx-test-appid',
            'mchid' => 'mch-test-001',
            'out_trade_no' => $order->order_no,
            'transaction_id' => 'wx-txn-001',
            'trade_state' => 'SUCCESS',
            'trade_state_desc' => '支付成功',
            'success_time' => '2026-12-16T10:00:00+08:00',
            'amount' => ['total' => $amount, 'payer_total' => $amount, 'currency' => 'CNY'],
        ];
    }
}
