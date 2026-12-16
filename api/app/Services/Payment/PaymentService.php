<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Contracts\PaymentGateway;
use App\Enums\ErrorCode;
use App\Enums\OrderStatus;
use App\Exceptions\BizException;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\Orders\OrderStateMachine;
use App\Services\Printing\PrintService;
use Illuminate\Support\Facades\DB;

final class PaymentService
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly OrderStateMachine $stateMachine,
        private readonly PrintService $prints,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function initiate(User $user, string $orderNo): array
    {
        $order = Order::query()
            ->where('order_no', $orderNo)
            ->where('user_id', $user->getKey())
            ->first();

        if (! $order instanceof Order) {
            throw new BizException(ErrorCode::NotFound);
        }

        if (! is_string($user->openid) || $user->openid === '') {
            throw new BizException(ErrorCode::WechatAuthFailed, '请先完成微信登录');
        }

        $transaction = DB::transaction(function () use ($order): PaymentTransaction {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->first();

            if (! $locked instanceof Order) {
                throw new BizException(ErrorCode::NotFound);
            }

            if ($locked->status !== OrderStatus::WaitPay) {
                throw new BizException(ErrorCode::OrderNotPayable);
            }

            if ($locked->expire_at !== null && $locked->expire_at->isPast()) {
                throw new BizException(ErrorCode::OrderExpired);
            }

            $existing = PaymentTransaction::query()
                ->where('out_trade_no', $locked->order_no)
                ->lockForUpdate()
                ->first();

            if ($existing instanceof PaymentTransaction) {
                if ($existing->status === PaymentTransaction::STATUS_SUCCESS) {
                    throw new BizException(ErrorCode::OrderNotPayable);
                }

                if ($existing->order_id !== $locked->getKey() || $existing->amount !== $locked->pay_amount) {
                    throw new BizException(ErrorCode::PaymentGatewayError);
                }

                if ($existing->status !== PaymentTransaction::STATUS_PENDING) {
                    $existing->forceFill([
                        'status' => PaymentTransaction::STATUS_PENDING,
                        'raw_notify' => null,
                    ])->save();
                }

                return $existing;
            }

            return PaymentTransaction::query()->create([
                'store_id' => $locked->store_id,
                'order_id' => $locked->getKey(),
                'order_no' => $locked->order_no,
                'out_trade_no' => $locked->order_no,
                'transaction_id' => null,
                'channel' => 'wechat',
                'type' => PaymentTransaction::TYPE_PAYMENT,
                'amount' => $locked->pay_amount,
                'status' => PaymentTransaction::STATUS_PENDING,
                'raw_notify' => null,
            ]);
        });

        $order->refresh();

        try {
            $payment = $this->gateway->createPayment($order, $user, $transaction);
        } catch (BizException $exception) {
            if (in_array($exception->errorCode, [ErrorCode::WechatPayNotConfigured, ErrorCode::WechatAuthFailed], true)) {
                $transaction->forceFill(['status' => PaymentTransaction::STATUS_FAILED])->save();
            }

            throw $exception;
        }

        return [
            'order_no' => $order->order_no,
            'out_trade_no' => $transaction->out_trade_no,
            'pay_amount' => $transaction->amount,
            'payment' => $payment,
        ];
    }

    /**
     * @param  array{event_type: string|null, resource: array<string, mixed>}  $notification
     */
    public function handleNotification(array $notification): void
    {
        if (($notification['event_type'] ?? null) !== 'TRANSACTION.SUCCESS') {
            return;
        }

        $this->applyPaymentResource($notification['resource']);
    }

    /**
     * Shared by signed notifications and active payment queries.
     *
     * @param  array<string, mixed>  $resource
     */
    public function applyPaymentResource(array $resource): void
    {
        $outTradeNo = $resource['out_trade_no'] ?? null;
        $transactionId = $resource['transaction_id'] ?? null;
        $amountData = $resource['amount'] ?? null;
        $amount = is_array($amountData) ? ($amountData['total'] ?? null) : null;

        if (
            ($resource['trade_state'] ?? null) !== 'SUCCESS'
            || ! is_string($outTradeNo) || $outTradeNo === ''
            || ! is_string($transactionId) || $transactionId === ''
            || ! is_int($amount)
            || ($resource['appid'] ?? null) !== config('services.wechat.mini_app_id')
            || ($resource['mchid'] ?? null) !== config('services.wechat.pay.mch_id')
        ) {
            throw new BizException(ErrorCode::PaymentNotificationInvalid);
        }

        DB::transaction(function () use ($outTradeNo, $transactionId, $amount, $resource): void {
            $snapshot = PaymentTransaction::query()
                ->where('out_trade_no', $outTradeNo)
                ->first();

            if (! $snapshot instanceof PaymentTransaction) {
                throw new BizException(ErrorCode::PaymentNotificationInvalid);
            }

            // Keep lock ordering aligned with order creation and expiry: order first, then payment row.
            $order = Order::query()->whereKey($snapshot->order_id)->lockForUpdate()->first();
            $transaction = PaymentTransaction::query()->whereKey($snapshot->getKey())->lockForUpdate()->first();

            if (
                ! $order instanceof Order
                || ! $transaction instanceof PaymentTransaction
                || $transaction->channel !== 'wechat'
                || $transaction->type !== PaymentTransaction::TYPE_PAYMENT
            ) {
                throw new BizException(ErrorCode::PaymentNotificationInvalid);
            }

            if ($transaction->status === PaymentTransaction::STATUS_SUCCESS) {
                return;
            }

            if ($transaction->amount !== $amount) {
                throw new BizException(ErrorCode::PaymentNotificationInvalid);
            }

            if (
                $order->order_no !== $transaction->order_no
                || $order->pay_amount !== $amount
                || $order->status !== OrderStatus::WaitPay
            ) {
                throw new BizException(ErrorCode::PaymentNotificationInvalid);
            }

            $now = now();
            $order = $this->stateMachine->transition($order, OrderStatus::Paid, [
                'paid_amount' => $amount,
                'paid_at' => $now,
                'pay_trade_no' => $transactionId,
            ]);
            $transaction->forceFill([
                'status' => PaymentTransaction::STATUS_SUCCESS,
                'transaction_id' => $transactionId,
                'raw_notify' => [
                    'trade_state' => 'SUCCESS',
                    'transaction_id' => $transactionId,
                    'amount' => $resource['amount'] ?? null,
                    'success_time' => $resource['success_time'] ?? null,
                ],
            ])->save();

            $this->prints->enqueueForPaidOrder($order);
        });
    }
}
