<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Contracts\PaymentGateway;
use App\Enums\ErrorCode;
use App\Enums\OrderStatus;
use App\Enums\TableStatus;
use App\Exceptions\BizException;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\PrintJob;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Support\FakePaymentGateway;
use Tests\TestCase;

class ReconcilePaymentsCommandTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_reconcile_marks_successful_pending_payment_paid_and_enqueues_print_jobs(): void
    {
        config([
            'services.wechat.mini_app_id' => 'wx-test-appid',
            'services.wechat.pay.mch_id' => 'mch-test-001',
        ]);
        $gateway = $this->fakeGateway();
        $store = Store::factory()->create();
        $order = Order::factory()->for($store)->for(User::factory())->create([
            'status' => OrderStatus::WaitPay,
            'total_amount' => 1800,
            'pay_amount' => 1800,
            'expire_at' => now()->addMinutes(15),
        ]);
        $transaction = PaymentTransaction::factory()->create([
            'store_id' => $store->getKey(),
            'order_id' => $order->getKey(),
            'order_no' => $order->order_no,
            'out_trade_no' => $order->order_no,
            'transaction_id' => null,
            'channel' => 'wechat',
            'type' => PaymentTransaction::TYPE_PAYMENT,
            'amount' => 1800,
            'status' => PaymentTransaction::STATUS_PENDING,
        ]);
        $gateway->queryResponses[$order->order_no] = [
            'appid' => 'wx-test-appid',
            'mchid' => 'mch-test-001',
            'out_trade_no' => $order->order_no,
            'transaction_id' => 'wx-txn-reconcile-001',
            'trade_state' => 'SUCCESS',
            'amount' => ['total' => 1800, 'currency' => 'CNY'],
            'success_time' => '2026-12-16T10:00:00+08:00',
        ];

        $this->artisan('payments:reconcile')
            ->expectsOutputToContain('checked=1 updated=1 skipped=0 failed=0')
            ->assertSuccessful();

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertSame(PaymentTransaction::STATUS_SUCCESS, $transaction->fresh()->status);
        $this->assertSame('wx-txn-reconcile-001', $transaction->fresh()->transaction_id);
        $this->assertSame(2, PrintJob::query()->where('order_id', $order->getKey())->count());
        $this->assertSame([$order->order_no], $gateway->queries);
    }

    public function test_reconcile_marks_successful_pending_refund_refunded(): void
    {
        config(['services.wechat.pay.mch_id' => 'mch-test-001']);
        $gateway = $this->fakeGateway();
        $store = Store::factory()->create();
        $table = DiningTable::factory()->for($store)->create(['status' => TableStatus::Occupied]);
        $order = Order::factory()->for($store)->for(User::factory())->create([
            'status' => OrderStatus::Refunding,
            'total_amount' => 1800,
            'pay_amount' => 1800,
            'paid_amount' => 1800,
            'paid_at' => now(),
            'refund_amount' => 0,
            'table_id' => $table->getKey(),
        ]);
        $table->update(['current_order_id' => $order->getKey()]);
        PaymentTransaction::factory()->create([
            'store_id' => $store->getKey(),
            'order_id' => $order->getKey(),
            'order_no' => $order->order_no,
            'out_trade_no' => $order->order_no,
            'transaction_id' => 'wx-pay-001',
            'channel' => 'wechat',
            'type' => PaymentTransaction::TYPE_PAYMENT,
            'amount' => 1800,
            'status' => PaymentTransaction::STATUS_SUCCESS,
        ]);
        $refund = PaymentTransaction::factory()->create([
            'store_id' => $store->getKey(),
            'order_id' => $order->getKey(),
            'order_no' => $order->order_no,
            'out_trade_no' => 'RF'.$order->order_no,
            'transaction_id' => null,
            'channel' => 'wechat',
            'type' => PaymentTransaction::TYPE_REFUND,
            'amount' => 1800,
            'status' => PaymentTransaction::STATUS_PENDING,
            'raw_notify' => ['previous_status' => OrderStatus::Paid->value],
        ]);
        $gateway->queryRefundResponses[$refund->out_trade_no] = [
            'status' => 'SUCCESS',
            'out_trade_no' => $order->order_no,
            'out_refund_no' => $refund->out_trade_no,
            'refund_id' => 'wx-refund-reconcile-001',
            'amount' => ['refund' => 1800, 'total' => 1800],
        ];

        $this->artisan('payments:reconcile')
            ->expectsOutputToContain('checked=1 updated=1 skipped=0 failed=0')
            ->assertSuccessful();

        $this->assertSame(OrderStatus::Refunded, $order->fresh()->status);
        $this->assertSame(1800, $order->fresh()->refund_amount);
        $this->assertSame(PaymentTransaction::STATUS_SUCCESS, $refund->fresh()->status);
        $this->assertSame('wx-refund-reconcile-001', $refund->fresh()->transaction_id);
        $this->assertSame(TableStatus::NeedsCleaning, $table->fresh()->status);
        $this->assertSame([$refund->out_trade_no], $gateway->refundQueries);
    }

    public function test_reconcile_counts_skipped_and_failed_queries_without_throwing(): void
    {
        $gateway = $this->fakeGateway();
        $store = Store::factory()->create();
        $order = Order::factory()->for($store)->for(User::factory())->create();
        PaymentTransaction::factory()->create([
            'store_id' => $store->getKey(),
            'order_id' => $order->getKey(),
            'order_no' => $order->order_no,
            'out_trade_no' => $order->order_no,
            'channel' => 'wechat',
            'type' => PaymentTransaction::TYPE_PAYMENT,
            'amount' => 1800,
            'status' => PaymentTransaction::STATUS_PENDING,
        ]);
        $gateway->queryFailures[$order->order_no] = new BizException(ErrorCode::WechatPayNotConfigured);
        PaymentTransaction::factory()->create([
            'store_id' => $store->getKey(),
            'order_id' => $order->getKey(),
            'order_no' => $order->order_no,
            'out_trade_no' => 'RF'.$order->order_no,
            'channel' => 'wechat',
            'type' => PaymentTransaction::TYPE_REFUND,
            'amount' => 1800,
            'status' => PaymentTransaction::STATUS_PENDING,
            'raw_notify' => ['previous_status' => OrderStatus::Paid->value],
        ]);

        $this->artisan('payments:reconcile')
            ->expectsOutputToContain('checked=2 updated=0 skipped=1 failed=1')
            ->assertSuccessful();

        $this->assertSame(OrderStatus::WaitPay, $order->fresh()->status);
    }

    private function fakeGateway(): FakePaymentGateway
    {
        $gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $gateway);

        return $gateway;
    }
}
