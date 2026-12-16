<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Contracts\PrinterGateway;
use App\Models\PrintJob;
use Throwable;

final class FakePrinterGateway implements PrinterGateway
{
    public int $attempts = 0;

    public ?Throwable $failure = null;

    public function print(PrintJob $job): void
    {
        $this->attempts++;

        if ($this->failure instanceof Throwable) {
            throw $this->failure;
        }
    }
}
