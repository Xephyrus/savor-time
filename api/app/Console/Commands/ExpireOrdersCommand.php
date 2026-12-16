<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Orders\OrderExpiryService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('orders:close-expired {--limit=100}')]
#[Description('Close expired unpaid orders after verifying WeChat Pay status')]
class ExpireOrdersCommand extends Command
{
    public function handle(OrderExpiryService $expiry): int
    {
        $limit = max(1, min(500, (int) $this->option('limit')));
        $result = $expiry->closeExpired($limit);

        $this->info(sprintf(
            'closed=%d paid=%d skipped=%d',
            $result['closed'],
            $result['paid'],
            $result['skipped'],
        ));

        return self::SUCCESS;
    }
}
