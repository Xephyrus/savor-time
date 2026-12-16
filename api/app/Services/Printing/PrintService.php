<?php

declare(strict_types=1);

namespace App\Services\Printing;

use App\Contracts\PrinterGateway;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PrintJob;
use App\Support\Type;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class PrintService
{
    public function __construct(private readonly PrinterGateway $gateway) {}

    public function enqueueForPaidOrder(Order $order): void
    {
        $order->loadMissing(['items', 'store']);

        if (PrintJob::query()->where('order_id', $order->getKey())->exists()) {
            return;
        }

        $payload = [
            'order_no' => $order->order_no,
            'store_name' => $order->store?->name,
            'table_no' => $order->table_no,
            'order_type' => $order->order_type?->value,
            'order_type_label' => $order->order_type?->label(),
            'dining_count' => $order->dining_count,
            'tableware_count' => $order->tableware_count,
            'pay_amount' => $order->pay_amount,
            'remark' => $order->remark,
            'items' => $order->items->map(static function (mixed $item): array {
                $item = Type::as($item, OrderItem::class);

                return [
                    'dish_name' => $item->dish_name,
                    'spec_name' => $item->spec_name,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'amount' => $item->amount,
                    'attrs' => $item->attrs,
                ];
            })->all(),
            'paid_at' => $order->paid_at?->toIso8601String(),
        ];

        foreach ([PrintJob::TYPE_KITCHEN, PrintJob::TYPE_FRONT] as $jobType) {
            PrintJob::query()->create([
                'store_id' => $order->store_id,
                'order_id' => $order->getKey(),
                'printer_id' => null,
                'job_type' => $jobType,
                'payload' => $payload,
                'status' => PrintJob::STATUS_PENDING,
                'retry_count' => 0,
            ]);
        }
    }

    /**
     * @return array{processed: int, succeeded: int, failed: int, deferred: int}
     */
    public function processDue(int $limit = 20): array
    {
        $limit = max(1, min(200, $limit));
        $jobs = PrintJob::query()
            ->where('status', PrintJob::STATUS_PENDING)
            ->where(static function ($query): void {
                $query->whereNull('next_retry_at')->orWhere('next_retry_at', '<=', now());
            })
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $result = ['processed' => 0, 'succeeded' => 0, 'failed' => 0, 'deferred' => 0];

        foreach ($jobs as $job) {
            $lock = Cache::lock('print:job:'.$job->getKey(), 60);

            if (! $lock->get()) {
                continue;
            }

            try {
                $fresh = $job->fresh();

                if (! $fresh instanceof PrintJob || $fresh->status !== PrintJob::STATUS_PENDING) {
                    continue;
                }

                $result['processed']++;

                if ($this->process($fresh)) {
                    $result['succeeded']++;
                } elseif ($fresh->fresh()?->status === PrintJob::STATUS_FAILED) {
                    $result['failed']++;
                } else {
                    $result['deferred']++;
                }
            } finally {
                $lock->release();
            }
        }

        return $result;
    }

    public function process(PrintJob $job): bool
    {
        if ($job->status !== PrintJob::STATUS_PENDING) {
            return false;
        }

        try {
            $this->gateway->print($job);
            $job->forceFill([
                'status' => PrintJob::STATUS_SUCCESS,
                'last_error' => null,
                'next_retry_at' => null,
            ])->save();

            return true;
        } catch (Throwable $exception) {
            $retryCount = $job->retry_count + 1;
            $maxRetries = max(1, (int) config('savor.print.max_retries', 5));
            $lastError = Str::limit($exception->getMessage(), 255, '');

            if ($retryCount >= $maxRetries) {
                $job->forceFill([
                    'status' => PrintJob::STATUS_FAILED,
                    'retry_count' => $retryCount,
                    'last_error' => $lastError,
                    'next_retry_at' => null,
                ])->save();
                Log::error('print.job.failed', [
                    'print_job_id' => $job->getKey(),
                    'order_id' => $job->order_id,
                    'retry_count' => $retryCount,
                ]);
            } else {
                $delay = max(1, (int) config('savor.print.base_retry_seconds', 30)) * (2 ** ($retryCount - 1));
                $job->forceFill([
                    'status' => PrintJob::STATUS_PENDING,
                    'retry_count' => $retryCount,
                    'last_error' => $lastError,
                    'next_retry_at' => now()->addSeconds($delay),
                ])->save();
            }

            return false;
        }
    }

    public function retry(PrintJob $job): PrintJob
    {
        $job->forceFill([
            'status' => PrintJob::STATUS_PENDING,
            'retry_count' => 0,
            'last_error' => null,
            'next_retry_at' => null,
        ])->save();

        return $job->refresh();
    }
}
