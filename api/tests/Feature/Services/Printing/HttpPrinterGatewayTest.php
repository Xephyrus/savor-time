<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Printing;

use App\Contracts\PrinterGateway;
use App\Models\PrintJob;
use App\Services\Printing\HttpPrinterGateway;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class HttpPrinterGatewayTest extends TestCase
{
    public function test_http_driver_sends_signed_print_job_without_leaking_secret(): void
    {
        $secret = 'test-webhook-secret-not-production';
        config([
            'savor.print.driver' => 'http',
            'savor.print.webhook_url' => 'https://printer.example.test/jobs',
            'savor.print.webhook_secret' => $secret,
            'savor.print.webhook_timeout' => 5,
        ]);
        $this->app->forgetInstance(PrinterGateway::class);
        $this->assertInstanceOf(HttpPrinterGateway::class, $this->app->make(PrinterGateway::class));
        Http::preventStrayRequests();
        Http::fake([
            'https://printer.example.test/jobs' => Http::response(['ok' => true], 200),
        ]);
        $job = $this->printJob();

        $this->app->make(PrinterGateway::class)->print($job);

        Http::assertSent(function (ClientRequest $request) use ($secret): bool {
            $data = $request->data();

            return $request->method() === 'POST'
                && $request->url() === 'https://printer.example.test/jobs'
                && $request->header('X-Savor-Event')[0] === 'print.job'
                && $data['event'] === 'print.job'
                && $data['job_id'] === 101
                && $data['store_id'] === 7
                && $data['order_id'] === 9
                && $data['printer_id'] === 'KDS-01'
                && $data['payload']['order_no'] === 'SO20261216000001'
                && $data['payload']['items'][0]['dish_name'] === '招牌牛肉饭'
                && $request->header('X-Savor-Signature')[0] === hash_hmac('sha256', $request->body(), $secret)
                && ! str_contains($request->body(), $secret);
        });
    }

    public function test_http_driver_requires_webhook_url(): void
    {
        config([
            'savor.print.driver' => 'http',
            'savor.print.webhook_url' => null,
        ]);
        Http::preventStrayRequests();
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('打印 Webhook 地址尚未配置');

        (new HttpPrinterGateway)->print($this->printJob());
    }

    public function test_http_driver_throws_when_printer_service_returns_error(): void
    {
        config([
            'savor.print.driver' => 'http',
            'savor.print.webhook_url' => 'https://printer.example.test/jobs',
            'savor.print.webhook_secret' => null,
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://printer.example.test/jobs' => Http::response(['message' => 'offline'], 500),
        ]);

        try {
            (new HttpPrinterGateway)->print($this->printJob());
            $this->fail('Expected printer webhook error.');
        } catch (RuntimeException $exception) {
            $this->assertSame('打印服务返回错误状态 500', $exception->getMessage());
        }
    }

    private function printJob(): PrintJob
    {
        $job = new PrintJob;
        $job->forceFill([
            'id' => 101,
            'store_id' => 7,
            'order_id' => 9,
            'job_type' => PrintJob::TYPE_KITCHEN,
            'printer_id' => 'KDS-01',
            'payload' => [
                'order_no' => 'SO20261216000001',
                'items' => [['dish_name' => '招牌牛肉饭', 'quantity' => 2]],
            ],
        ]);

        return $job;
    }
}
