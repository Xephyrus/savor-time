<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\PrintJob;

interface PrinterGateway
{
    public function print(PrintJob $job): void;
}
