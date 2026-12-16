<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\MenuController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PaymentController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)->name('api.health');
Route::get('/menu', MenuController::class)->name('api.menu.index');
Route::post('/pay/notify', [PaymentController::class, 'notify'])->name('api.pay.notify');

Route::post('/auth/wechat', [AuthController::class, 'wechat'])
    ->middleware('throttle:20,1')
    ->name('api.auth.wechat');
Route::post('/auth/refresh', [AuthController::class, 'refresh'])
    ->middleware('throttle:30,1')
    ->name('api.auth.refresh');

Route::middleware('auth.jwt')->group(function (): void {
    Route::get('/auth/me', [AuthController::class, 'me'])->name('api.auth.me');
    Route::post('/auth/logout', [AuthController::class, 'logout'])->name('api.auth.logout');

    Route::get('/stores/{store}/cart', [CartController::class, 'show'])->name('api.cart.show');
    Route::put('/stores/{store}/cart/items/{sku}', [CartController::class, 'updateItem'])->name('api.cart.items.update');
    Route::delete('/stores/{store}/cart/items/{sku}', [CartController::class, 'destroyItem'])->name('api.cart.items.destroy');
    Route::delete('/stores/{store}/cart', [CartController::class, 'clear'])->name('api.cart.clear');

    Route::get('/orders', [OrderController::class, 'index'])->name('api.orders.index');
    Route::post('/orders', [OrderController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('api.orders.store');
    Route::get('/orders/{orderNo}', [OrderController::class, 'show'])->name('api.orders.show');
    Route::post('/orders/{orderNo}/pay', [PaymentController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('api.orders.pay');
    Route::post('/orders/{orderNo}/cancel', [OrderController::class, 'cancel'])
        ->middleware('throttle:20,1')
        ->name('api.orders.cancel');
});
