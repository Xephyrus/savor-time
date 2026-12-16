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
