<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Payment\PaymentReconciliationService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('payments:reconcile {--limit=50}')]
#[Description('Query pending WeChat payments and refunds, then apply finalized results')]
class ReconcilePaymentsCommand extends Command
{
    public function handle(PaymentReconciliationService $service): int
    {
        $limit = max(1, min(200, (int) $this->option('limit')));
        $counts = $service->reconcilePending($limit);
        $this->info(sprintf(
            'checked=%d updated=%d skipped=%d failed=%d',
            $counts['checked'],
            $counts['updated'],
            $counts['skipped'],
            $counts['failed'],
        ));

        return self::SUCCESS;
    }
}
