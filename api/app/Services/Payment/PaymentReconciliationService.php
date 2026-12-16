<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Contracts\PaymentGateway;
use App\Models\PaymentTransaction;
use Illuminate\Support\Facades\Log;
use Throwable;

final class PaymentReconciliationService
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly PaymentService $payments,
    ) {}

    /**
     * @return array{checked: int, updated: int, skipped: int, failed: int}
     */
    public function reconcilePending(int $limit = 50): array
    {
        $counts = ['checked' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];
        $pendingPayments = PaymentTransaction::query()
            ->where('type', PaymentTransaction::TYPE_PAYMENT)
            ->where('status', PaymentTransaction::STATUS_PENDING)
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($pendingPayments as $transaction) {
            $counts['checked']++;

            try {
                $remote = $this->gateway->queryPayment($transaction->out_trade_no);

                if (($remote['trade_state'] ?? null) === 'SUCCESS') {
                    $this->payments->applyPaymentResource($remote);
                    $counts['updated']++;
                } else {
                    $counts['skipped']++;
                }
            } catch (Throwable $exception) {
                $counts['failed']++;
                Log::warning('payment.reconcile_payment_failed', [
                    'out_trade_no' => $transaction->out_trade_no,
                    'exception' => $exception::class,
                ]);
            }
        }

        $pendingRefunds = PaymentTransaction::query()
            ->where('type', PaymentTransaction::TYPE_REFUND)
            ->where('status', PaymentTransaction::STATUS_PENDING)
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($pendingRefunds as $transaction) {
            $counts['checked']++;

            try {
                $remote = $this->gateway->queryRefund($transaction->out_trade_no);
                $status = $remote['refund_status'] ?? $remote['status'] ?? null;

                if (in_array($status, ['SUCCESS', 'CLOSED', 'ABNORMAL', 'FAILED'], true)) {
                    $remote['refund_status'] = $status;
                    $remote['out_refund_no'] ??= $transaction->out_trade_no;

                    if (! isset($remote['amount'])) {
                        $remote['amount'] = ['refund' => $transaction->amount];
                    }

                    $this->payments->applyRefundResource($remote);
                    $counts['updated']++;
                } else {
                    $counts['skipped']++;
                }
            } catch (Throwable $exception) {
                $counts['failed']++;
                Log::warning('payment.reconcile_refund_failed', [
                    'out_refund_no' => $transaction->out_trade_no,
                    'exception' => $exception::class,
                ]);
            }
        }

        return $counts;
    }
}
