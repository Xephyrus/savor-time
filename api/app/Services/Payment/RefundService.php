<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Contracts\PaymentGateway;
use App\Enums\ErrorCode;
use App\Enums\OrderStatus;
use App\Enums\StorePermission;
use App\Exceptions\BizException;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\Admin\StoreAccessService;
use App\Services\Orders\OrderService;
use App\Services\Orders\OrderStateMachine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class RefundService
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly OrderService $orders,
        private readonly OrderStateMachine $stateMachine,
        private readonly StoreAccessService $access,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function request(User $user, string $orderNo, ?string $reason = null): array
    {
        $order = Order::query()->where('order_no', $orderNo)->first();

        if (! $order instanceof Order) {
            throw new BizException(ErrorCode::NotFound);
        }

        $this->access->authorize($user, $order->store_id, StorePermission::OrdersRefund);
        $this->gateway->ensureConfigured();

        $result = DB::transaction(function () use ($user, $orderNo, $reason): array {
            $locked = Order::query()->where('order_no', $orderNo)->lockForUpdate()->first();

            if (! $locked instanceof Order) {
                throw new BizException(ErrorCode::NotFound);
            }

            $this->access->authorize($user, $locked->store_id, StorePermission::OrdersRefund);
            $allowed = [
                OrderStatus::Paid,
                OrderStatus::Preparing,
                OrderStatus::Ready,
                OrderStatus::Refunding,
            ];

            if (! in_array($locked->status, $allowed, true)) {
                throw new BizException(ErrorCode::OrderNotRefundable);
            }

            $payment = PaymentTransaction::query()
                ->where('order_id', $locked->getKey())
                ->where('type', PaymentTransaction::TYPE_PAYMENT)
                ->where('status', PaymentTransaction::STATUS_SUCCESS)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if (
                ! $payment instanceof PaymentTransaction
                || $payment->amount <= 0
                || $payment->amount !== $locked->paid_amount
            ) {
                throw new BizException(ErrorCode::OrderNotRefundable);
            }

            $refundNo = 'RF'.$locked->order_no;
            $refund = PaymentTransaction::query()
                ->where('out_trade_no', $refundNo)
                ->lockForUpdate()
                ->first();

            if (
                $refund instanceof PaymentTransaction
                && ($refund->type !== PaymentTransaction::TYPE_REFUND || $refund->order_id !== $locked->getKey())
            ) {
                throw new BizException(ErrorCode::OrderNotRefundable);
            }

            if ($refund instanceof PaymentTransaction && $refund->status === PaymentTransaction::STATUS_SUCCESS) {
                return [
                    'order' => $locked,
                    'payment' => $payment,
                    'refund' => $refund,
                    'already_refunded' => true,
                ];
            }

            $meta = $refund instanceof PaymentTransaction && is_array($refund->raw_notify)
                ? $refund->raw_notify
                : [];
            $meta['previous_status'] = $locked->status->value;
            $meta['reason'] = $reason;

            if (! $refund instanceof PaymentTransaction) {
                $refund = PaymentTransaction::query()->create([
                    'store_id' => $locked->store_id,
                    'order_id' => $locked->getKey(),
                    'order_no' => $locked->order_no,
                    'out_trade_no' => $refundNo,
                    'transaction_id' => $payment->transaction_id,
                    'channel' => 'wechat',
                    'type' => PaymentTransaction::TYPE_REFUND,
                    'amount' => $payment->amount,
                    'status' => PaymentTransaction::STATUS_PENDING,
                    'raw_notify' => $meta,
                ]);
            } else {
                if ($refund->amount !== $payment->amount) {
                    throw new BizException(ErrorCode::OrderNotRefundable);
                }

                $refund->forceFill([
                    'status' => PaymentTransaction::STATUS_PENDING,
                    'transaction_id' => $payment->transaction_id,
                    'raw_notify' => $meta,
                ])->save();
            }

            if ($locked->status !== OrderStatus::Refunding) {
                $locked = $this->stateMachine->transition($locked, OrderStatus::Refunding);
            }

            return [
                'order' => $locked,
                'payment' => $payment,
                'refund' => $refund->fresh(),
                'already_refunded' => false,
            ];
        });

        /** @var Order $orderModel */
        $orderModel = $result['order'];
        /** @var PaymentTransaction $payment */
        $payment = $result['payment'];
        /** @var PaymentTransaction $refund */
        $refund = $result['refund'];

        if (! $result['already_refunded']) {
            try {
                $response = $this->gateway->refund($orderModel, $payment, $refund, $reason);
            } catch (Throwable $exception) {
                Log::warning('wechat_pay.refund_request_failed', [
                    'order_no' => $orderNo,
                    'exception' => $exception::class,
                ]);

                throw $exception;
            }

            $refundId = $response['refund_id'] ?? null;
            $meta = is_array($refund->raw_notify) ? $refund->raw_notify : [];
            $meta['last_response_status'] = $response['status'] ?? null;
            $refund->forceFill([
                'transaction_id' => is_string($refundId) && $refundId !== ''
                    ? $refundId
                    : $refund->transaction_id,
                'raw_notify' => $meta,
            ])->save();
        }

        return [
            'order' => $this->orders->present($orderModel->fresh(['items'])),
            'refund' => $this->presentRefund($refund->fresh()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentRefund(PaymentTransaction $refund): array
    {
        $labels = [
            PaymentTransaction::STATUS_PENDING => '退款处理中',
            PaymentTransaction::STATUS_SUCCESS => '退款成功',
            PaymentTransaction::STATUS_FAILED => '退款失败',
        ];

        return [
            'id' => $refund->getKey(),
            'out_refund_no' => $refund->out_trade_no,
            'refund_id' => $refund->transaction_id,
            'amount' => $refund->amount,
            'status' => $refund->status,
            'status_label' => $labels[$refund->status] ?? '退款处理中',
        ];
    }
}
