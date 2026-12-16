<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Contracts\PaymentGateway;
use App\Enums\ErrorCode;
use App\Exceptions\BizException;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\User;
use Illuminate\Http\Request;
use Throwable;

final class FakePaymentGateway implements PaymentGateway
{
    public bool $configured = true;

    /**
     * @var list<array{order_no: string, out_trade_no: string}>
     */
    public array $createdPayments = [];

    /**
     * @var list<string>
     */
    public array $queries = [];

    /**
     * @var array<string, array<string, mixed>>
     */
    public array $queryResponses = [];

    /**
     * @var array<string, Throwable>
     */
    public array $queryFailures = [];

    /**
     * @var array{event_type: string|null, resource: array<string, mixed>}|null
     */
    public ?array $notification = null;

    /**
     * @var list<array{order_no: string, out_refund_no: string, amount: int, reason: ?string}>
     */
    public array $refundRequests = [];

    public ?Throwable $refundFailure = null;

    /**
     * @var array<string, array<string, mixed>>
     */
    public array $queryRefundResponses = [];

    /**
     * @var list<string>
     */
    public array $refundQueries = [];

    public function ensureConfigured(): void
    {
        if (! $this->configured) {
            throw new BizException(ErrorCode::WechatPayNotConfigured);
        }
    }

    /**
     * @return array<string, string>
     */
    public function createPayment(Order $order, User $user, PaymentTransaction $transaction): array
    {
        $this->createdPayments[] = [
            'order_no' => $order->order_no,
            'out_trade_no' => $transaction->out_trade_no,
        ];

        return [
            'appId' => 'wx-test-appid',
            'timeStamp' => '1700000000',
            'nonceStr' => 'fake-nonce',
            'package' => 'prepay_id=wx-prepay-test-001',
            'signType' => 'RSA',
            'paySign' => 'fake-signature',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function queryPayment(string $outTradeNo): array
    {
        $this->queries[] = $outTradeNo;

        if (isset($this->queryFailures[$outTradeNo])) {
            throw $this->queryFailures[$outTradeNo];
        }

        return $this->queryResponses[$outTradeNo] ?? [
            'trade_state' => 'NOTPAY',
            'out_trade_no' => $outTradeNo,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function refund(
        Order $order,
        PaymentTransaction $payment,
        PaymentTransaction $refund,
        ?string $reason = null,
    ): array {
        if ($this->refundFailure instanceof Throwable) {
            throw $this->refundFailure;
        }

        $this->refundRequests[] = [
            'order_no' => $order->order_no,
            'out_refund_no' => $refund->out_trade_no,
            'amount' => $refund->amount,
            'reason' => $reason,
        ];

        return $this->queryRefundResponses[$refund->out_trade_no] ?? [
            'refund_id' => 'wx-refund-'.$refund->getKey(),
            'out_refund_no' => $refund->out_trade_no,
            'status' => 'PROCESSING',
            'amount' => ['refund' => $refund->amount, 'total' => $payment->amount],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function queryRefund(string $outRefundNo): array
    {
        $this->refundQueries[] = $outRefundNo;

        return $this->queryRefundResponses[$outRefundNo] ?? [
            'status' => 'PROCESSING',
            'out_refund_no' => $outRefundNo,
        ];
    }

    /**
     * @return array{event_type: string|null, resource: array<string, mixed>}
     */
    public function verifyNotification(Request $request): array
    {
        if ($this->notification === null) {
            throw new BizException(ErrorCode::PaymentNotificationInvalid);
        }

        return $this->notification;
    }
}
