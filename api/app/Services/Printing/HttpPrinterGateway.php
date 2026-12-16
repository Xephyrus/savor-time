<?php

declare(strict_types=1);

namespace App\Services\Printing;

use App\Contracts\PrinterGateway;
use App\Models\PrintJob;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

final class HttpPrinterGateway implements PrinterGateway
{
    public function print(PrintJob $job): void
    {
        $url = config('savor.print.webhook_url');

        if (! is_string($url) || $url === '') {
            throw new RuntimeException('打印 Webhook 地址尚未配置');
        }

        $body = json_encode([
            'event' => 'print.job',
            'job_id' => $job->getKey(),
            'store_id' => $job->store_id,
            'order_id' => $job->order_id,
            'job_type' => $job->job_type,
            'printer_id' => $job->printer_id,
            'payload' => $job->payload,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'X-Savor-Event' => 'print.job',
        ];
        $secret = config('savor.print.webhook_secret');

        if (is_string($secret) && $secret !== '') {
            $headers['X-Savor-Signature'] = hash_hmac('sha256', $body, $secret);
        }

        $response = Http::withHeaders($headers)
            ->timeout(max(1, (int) config('savor.print.webhook_timeout', 10)))
            ->withBody($body, 'application/json')
            ->post($url);

        if (! $response->successful()) {
            Log::warning('print.job.webhook_failed', [
                'print_job_id' => $job->getKey(),
                'http_status' => $response->status(),
            ]);

            throw new RuntimeException('打印服务返回错误状态 '.$response->status());
        }
    }
}
