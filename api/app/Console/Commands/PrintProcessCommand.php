<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Printing\PrintService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('print:process {--limit=20}')]
#[Description('Process due print jobs with retry and backoff')]
class PrintProcessCommand extends Command
{
    public function handle(PrintService $prints): int
    {
        $limit = max(1, min(200, (int) $this->option('limit')));
        $result = $prints->processDue($limit);

        $this->info(sprintf(
            'processed=%d succeeded=%d failed=%d deferred=%d',
            $result['processed'],
            $result['succeeded'],
            $result['failed'],
            $result['deferred'],
        ));

        return self::SUCCESS;
    }
}
