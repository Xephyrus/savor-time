<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\System\PreflightService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('savor:preflight {--strict : Treat warnings as blocking}')]
#[Description('Check environment, database, cache, storage and WeChat configuration before deployment')]
class PreflightCommand extends Command
{
    public function handle(PreflightService $service): int
    {
        $result = $service->run((bool) $this->option('strict'));

        foreach ($result['checks'] as $check) {
            $label = match ($check['status']) {
                'ok' => 'OK',
                'warn' => 'WARN',
                default => 'FAIL',
            };
            $this->line("[{$label}] {$check['name']}: {$check['message']}");
        }

        $this->line(sprintf(
            '汇总: passed=%d warnings=%d failed=%d',
            $result['passed'],
            $result['warnings'],
            $result['failed'],
        ));

        return $result['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
