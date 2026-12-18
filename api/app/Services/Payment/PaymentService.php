<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Contracts\PaymentGateway;
use App\Enums\ErrorCode;
use App\Enums\OrderStatus;
use App\Enums\TableStatus;
use App\Exceptions\BizException;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\Marketing\CouponService;
use App\Services\Marketing\MemberPointService;
use App\Services\Marketing\MemberStoredValueService;
use App\Services\Orders\OrderStateMachine;
use App\Services\Printing\PrintService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class PaymentService
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly OrderStateMachine $stateMachine,
        private readonly PrintService $prints,
        private readonly CouponService $coupons,
        private readonly MemberPointService $points,
        private readonly MemberStoredValueService $storedValue,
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
        $eventType = $notification['event_type'] ?? null;

        if ($eventType === 'TRANSACTION.SUCCESS') {
            $this->applyPaymentResource($notification['resource']);

            return;
        }

        if (is_string($eventType) && str_starts_with($eventType, 'REFUND.')) {
            $this->applyRefundResource($notification['resource']);
        }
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

            $now = new Carbon;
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
            $this->points->awardForPaidOrder($order);
        });
    }

    /**
     * Shared by signed refund notifications and active refund queries.
     *
     * @param  array<string, mixed>  $resource
     */
    public function applyRefundResource(array $resource): void
    {
        $refundNo = $resource['out_refund_no'] ?? null;
        $status = $resource['refund_status'] ?? $resource['status'] ?? null;
        $amountData = $resource['amount'] ?? null;
        $amount = is_array($amountData) ? ($amountData['refund'] ?? null) : null;
        $refundId = $resource['refund_id'] ?? null;

        if (
            ! is_string($refundNo) || $refundNo === ''
            || ! is_string($status)
            || ! is_int($amount)
            || ($resource['mchid'] ?? null) !== null
                && $resource['mchid'] !== config('services.wechat.pay.mch_id')
        ) {
            throw new BizException(ErrorCode::PaymentNotificationInvalid);
        }

        if (in_array($status, ['PROCESSING', 'PENDING'], true)) {
            return;
        }

        if (! in_array($status, ['SUCCESS', 'CLOSED', 'ABNORMAL', 'FAILED'], true)) {
            throw new BizException(ErrorCode::PaymentNotificationInvalid);
        }

        DB::transaction(function () use ($resource, $refundNo, $status, $amount, $refundId): void {
            $snapshot = PaymentTransaction::query()
                ->where('out_trade_no', $refundNo)
                ->where('type', PaymentTransaction::TYPE_REFUND)
                ->first();

            if (! $snapshot instanceof PaymentTransaction) {
                throw new BizException(ErrorCode::PaymentNotificationInvalid);
            }

            $order = Order::query()->whereKey($snapshot->order_id)->lockForUpdate()->first();
            $refund = PaymentTransaction::query()->whereKey($snapshot->getKey())->lockForUpdate()->first();

            if (
                ! $order instanceof Order
                || ! $refund instanceof PaymentTransaction
                || $refund->type !== PaymentTransaction::TYPE_REFUND
                || $refund->channel !== 'wechat'
                || $refund->amount !== $amount
                || $order->order_no !== $refund->order_no
                || (isset($resource['out_trade_no']) && $resource['out_trade_no'] !== $order->order_no)
            ) {
                throw new BizException(ErrorCode::PaymentNotificationInvalid);
            }

            if ($refund->status === PaymentTransaction::STATUS_SUCCESS) {
                return;
            }

            $meta = is_array($refund->raw_notify) ? $refund->raw_notify : [];
            $meta['last_notify'] = $resource;

            if ($status === 'SUCCESS') {
                if (! in_array($order->status, [OrderStatus::Refunding, OrderStatus::Refunded], true)) {
                    throw new BizException(ErrorCode::PaymentNotificationInvalid);
                }

                if ($order->status === OrderStatus::Refunding) {
                    $order = $this->stateMachine->transition($order, OrderStatus::Refunded, [
                        'refund_amount' => $amount,
                    ]);
                    $this->coupons->restoreForOrder($order);
                    $this->points->reverseForRefundedOrder($order);
                    $this->storedValue->restoreForRefundedOrder($order);
                    $this->markTableNeedsCleaning($order);
                }

                $refund->forceFill([
                    'status' => PaymentTransaction::STATUS_SUCCESS,
                    'transaction_id' => is_string($refundId) && $refundId !== ''
                        ? $refundId
                        : $refund->transaction_id,
                    'raw_notify' => $meta,
                ])->save();

                return;
            }

            if ($order->status === OrderStatus::Refunding) {
                $previousStatus = $meta['previous_status'] ?? null;
                $previous = is_string($previousStatus) ? OrderStatus::tryFrom($previousStatus) : null;

                if (
                    $previous instanceof OrderStatus
                    && in_array($previous, [OrderStatus::Paid, OrderStatus::Preparing, OrderStatus::Ready], true)
                ) {
                    $this->stateMachine->transition($order, $previous);
                }
            }

            $refund->forceFill([
                'status' => PaymentTransaction::STATUS_FAILED,
                'raw_notify' => $meta,
            ])->save();
        });
    }

    private function markTableNeedsCleaning(Order $order): void
    {
        if ($order->table_id === null) {
            return;
        }

        $table = DiningTable::query()
            ->whereKey($order->table_id)
            ->where('store_id', $order->store_id)
            ->lockForUpdate()
            ->first();

        if (
            $table instanceof DiningTable
            && $table->status === TableStatus::Occupied
            && (int) $table->current_order_id === (int) $order->getKey()
        ) {
            $table->status = TableStatus::NeedsCleaning;
            $table->current_order_id = null;
            $table->version++;
            $table->save();
        }
    }
}
