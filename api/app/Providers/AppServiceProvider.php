<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\PaymentGateway;
use App\Contracts\PrinterGateway;
use App\Services\Payment\WeChatPayGateway;
use App\Services\Printing\HttpPrinterGateway;
use App\Services\Printing\LogPrinterGateway;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(PaymentGateway::class, WeChatPayGateway::class);
        $this->app->singleton(PrinterGateway::class, function (): PrinterGateway {
            return config('savor.print.driver') === 'http'
                ? new HttpPrinterGateway
                : new LogPrinterGateway;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
