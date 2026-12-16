<?php

declare(strict_types=1);

namespace App\Services\Printing;

use App\Contracts\PrinterGateway;
use App\Models\PrintJob;
use Illuminate\Support\Facades\Log;

final class LogPrinterGateway implements PrinterGateway
{
    public function print(PrintJob $job): void
    {
        Log::info('print.job.simulated', [
            'print_job_id' => $job->getKey(),
            'order_id' => $job->order_id,
            'job_type' => $job->job_type,
        ]);
    }
}
