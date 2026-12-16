<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Order;
use App\Models\PrintJob;
use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PrintJob>
 */
class PrintJobFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'order_id' => Order::factory(),
            'printer_id' => null,
            'job_type' => PrintJob::TYPE_KITCHEN,
            'payload' => ['order_no' => 'SO-TEST'],
            'status' => PrintJob::STATUS_PENDING,
            'retry_count' => 0,
            'next_retry_at' => null,
            'last_error' => null,
        ];
    }
}
