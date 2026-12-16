<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Printing;

use App\Contracts\PrinterGateway;
use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Dish;
use App\Models\DishSku;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PrintJob;
use App\Models\Store;
use App\Models\User;
use App\Services\Printing\PrintService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use RuntimeException;
use Tests\Support\FakePrinterGateway;
use Tests\TestCase;

class PrintServiceTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_enqueue_creates_kitchen_and_front_jobs_once_and_processes_them(): void
    {
        $store = Store::factory()->create(['name' => '好食光门店']);
        $user = User::factory()->create();
        $order = Order::factory()->for($store)->for($user)->create([
            'order_no' => 'SO20261216000001',
            'status' => OrderStatus::Paid,
            'table_no' => 'A01',
            'pay_amount' => 3600,
        ]);
        $category = Category::factory()->for($store)->create();
        $dish = Dish::factory()->for($store)->for($category)->create(['name' => '招牌牛肉饭']);
        $sku = DishSku::factory()->for($store)->for($dish)->create(['spec_name' => '大份', 'price' => 1800]);
        OrderItem::query()->create([
            'order_id' => $order->getKey(),
            'store_id' => $store->getKey(),
            'dish_id' => $dish->getKey(),
            'sku_id' => $sku->getKey(),
            'dish_name' => '招牌牛肉饭',
            'spec_name' => '大份',
            'unit_price' => 1800,
            'quantity' => 2,
            'amount' => 3600,
            'attrs' => ['少辣'],
            'created_at' => now(),
        ]);
        $printer = new FakePrinterGateway;
        $this->app->instance(PrinterGateway::class, $printer);
        $service = $this->app->make(PrintService::class);

        $service->enqueueForPaidOrder($order);
        $service->enqueueForPaidOrder($order);

        $this->assertDatabaseCount('print_jobs', 2);
        $jobs = PrintJob::query()->orderBy('job_type')->get();
        $this->assertSame([PrintJob::TYPE_KITCHEN, PrintJob::TYPE_FRONT], $jobs->pluck('job_type')->all());
        $payload = $jobs[0]->payload;
        $this->assertSame('SO20261216000001', $payload['order_no']);
        $this->assertSame('好食光门店', $payload['store_name']);
        $this->assertSame('A01', $payload['table_no']);
        $this->assertSame('招牌牛肉饭', $payload['items'][0]['dish_name']);
        $this->assertSame(['少辣'], $payload['items'][0]['attrs']);

        $result = $service->processDue();

        $this->assertSame(['processed' => 2, 'succeeded' => 2, 'failed' => 0, 'deferred' => 0], $result);
        $this->assertSame(2, $printer->attempts);
        $this->assertSame(0, PrintJob::query()->where('status', '!=', PrintJob::STATUS_SUCCESS)->count());
    }

    public function test_failed_job_retries_with_backoff_then_fails_and_can_be_retried_manually(): void
    {
        $this->travelTo('2026-12-16 11:00:00');
        config([
            'savor.print.max_retries' => 2,
            'savor.print.base_retry_seconds' => 30,
        ]);
        $printer = new FakePrinterGateway;
        $printer->failure = new RuntimeException('printer offline');
        $this->app->instance(PrinterGateway::class, $printer);
        $job = PrintJob::factory()->create(['status' => PrintJob::STATUS_PENDING]);
        $service = $this->app->make(PrintService::class);

        $first = $service->processDue();

        $this->assertSame(['processed' => 1, 'succeeded' => 0, 'failed' => 0, 'deferred' => 1], $first);
        $job->refresh();
        $this->assertSame(PrintJob::STATUS_PENDING, $job->status);
        $this->assertSame(1, $job->retry_count);
        $this->assertSame('printer offline', $job->last_error);
        $this->assertTrue($job->next_retry_at?->equalTo(now()->addSeconds(30)));

        $notDue = $service->processDue();
        $this->assertSame(['processed' => 0, 'succeeded' => 0, 'failed' => 0, 'deferred' => 0], $notDue);
        $this->assertSame(1, $printer->attempts);

        $this->travel(31)->seconds();
        $second = $service->processDue();

        $this->assertSame(['processed' => 1, 'succeeded' => 0, 'failed' => 1, 'deferred' => 0], $second);
        $job->refresh();
        $this->assertSame(PrintJob::STATUS_FAILED, $job->status);
        $this->assertSame(2, $job->retry_count);
        $this->assertNull($job->next_retry_at);
        $this->assertSame(2, $printer->attempts);

        $service->retry($job);
        $printer->failure = null;
        $third = $service->processDue();

        $this->assertSame(['processed' => 1, 'succeeded' => 1, 'failed' => 0, 'deferred' => 0], $third);
        $job->refresh();
        $this->assertSame(PrintJob::STATUS_SUCCESS, $job->status);
        $this->assertSame(0, $job->retry_count);
        $this->assertNull($job->last_error);
        $this->assertSame(3, $printer->attempts);
    }
}
