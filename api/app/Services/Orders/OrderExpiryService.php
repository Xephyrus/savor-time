<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Contracts\PaymentGateway;
use App\Enums\OrderStatus;
use App\Exceptions\BizException;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Services\Payment\PaymentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class OrderExpiryService
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly PaymentService $payments,
        private readonly OrderStateMachine $stateMachine,
        private readonly OrderService $orders,
    ) {}

    /**
     * @return array{closed: int, paid: int, skipped: int}
     */
    public function closeExpired(int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        $orders = Order::query()
            ->where('status', OrderStatus::WaitPay->value)
            ->whereNotNull('expire_at')
            ->where('expire_at', '<=', now())
            ->orderBy('expire_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();
        $result = ['closed' => 0, 'paid' => 0, 'skipped' => 0];

        foreach ($orders as $order) {
            $outcome = $this->closeIfExpired($order);
            $result[$outcome]++;
        }

        return $result;
    }

    /**
     * @return 'closed'|'paid'|'skipped'
     */
    public function closeIfExpired(Order $order): string
    {
        return DB::transaction(function () use ($order): string {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->first();

            if (
                ! $locked instanceof Order
                || $locked->status !== OrderStatus::WaitPay
                || $locked->expire_at === null
                || $locked->expire_at->isFuture()
            ) {
                return 'skipped';
            }

            $transaction = PaymentTransaction::query()
                ->where('order_id', $locked->getKey())
                ->where('type', PaymentTransaction::TYPE_PAYMENT)
                ->where('channel', 'wechat')
                ->where('status', PaymentTransaction::STATUS_PENDING)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($transaction instanceof PaymentTransaction) {
                try {
                    $remote = $this->gateway->queryPayment($transaction->out_trade_no);
                } catch (BizException $exception) {
                    Log::warning('order.expiry_skipped_payment_query_failed', [
                        'order_no' => $locked->order_no,
                        'error_code' => $exception->errorCode->value,
                    ]);

                    return 'skipped';
                }

                $tradeState = $remote['trade_state'] ?? null;

                if ($tradeState === 'SUCCESS') {
                    $this->payments->applyPaymentResource($remote);

                    return 'paid';
                }

                if (! in_array($tradeState, ['NOTPAY', 'CLOSED', 'PAYERROR', 'REVOKED'], true)) {
                    Log::info('order.expiry_skipped_payment_pending', [
                        'order_no' => $locked->order_no,
                        'trade_state' => $tradeState,
                    ]);

                    return 'skipped';
                }

                $transaction->forceFill([
                    'status' => PaymentTransaction::STATUS_FAILED,
                    'raw_notify' => [
                        'trade_state' => $tradeState,
                        'closed_at' => now()->toIso8601String(),
                    ],
                ])->save();
            }

            $this->stateMachine->transition($locked, OrderStatus::Closed);
            $this->orders->releaseReservedResources($locked);

            return 'closed';
        });
    }
}
