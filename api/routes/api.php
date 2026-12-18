<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AdminAuthController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\CouponController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\MemberPointController;
use App\Http\Controllers\Api\MemberStoredValueController;
use App\Http\Controllers\Api\MenuController;
use App\Http\Controllers\Api\MerchantOrderController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\OrderPickupController;
use App\Http\Controllers\Api\OrderRefundApplicationController;
use App\Http\Controllers\Api\OrderReviewController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\StoreCategoryController;
use App\Http\Controllers\Api\StoreCouponController;
use App\Http\Controllers\Api\StoreDashboardController;
use App\Http\Controllers\Api\StoreDishController;
use App\Http\Controllers\Api\StoreDishSkuController;
use App\Http\Controllers\Api\StoreManagementController;
use App\Http\Controllers\Api\StoreMemberController;
use App\Http\Controllers\Api\StoreMemberPointController;
use App\Http\Controllers\Api\StoreMemberStoredValueController;
use App\Http\Controllers\Api\StoreMenuController;
use App\Http\Controllers\Api\StorePrintJobController;
use App\Http\Controllers\Api\StoreRefundApplicationController;
use App\Http\Controllers\Api\StoreReportController;
use App\Http\Controllers\Api\StoreReviewController;
use App\Http\Controllers\Api\StoreShiftController;
use App\Http\Controllers\Api\StoreStaffController;
use App\Http\Controllers\Api\StoreTableController;
use App\Http\Controllers\Api\StoreUploadController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)->name('api.health');
Route::get('/menu', MenuController::class)->name('api.menu.index');
Route::get('/coupons', [CouponController::class, 'index'])->name('api.coupons.index');
Route::post('/pay/notify', [PaymentController::class, 'notify'])->name('api.pay.notify');

Route::post('/auth/wechat', [AuthController::class, 'wechat'])
    ->middleware('throttle:20,1')
    ->name('api.auth.wechat');
Route::post('/auth/refresh', [AuthController::class, 'refresh'])
    ->middleware('throttle:30,1')
    ->name('api.auth.refresh');
Route::post('/admin/auth/login', [AdminAuthController::class, 'login'])
    ->middleware('throttle:10,1')
    ->name('api.admin.auth.login');

Route::middleware('auth.jwt')->group(function (): void {
    Route::get('/auth/me', [AuthController::class, 'me'])->name('api.auth.me');
    Route::post('/auth/logout', [AuthController::class, 'logout'])->name('api.auth.logout');
    Route::get('/coupons/my', [CouponController::class, 'mine'])->name('api.coupons.mine');
    Route::post('/coupons/{coupon}/claim', [CouponController::class, 'claim'])
        ->middleware('throttle:30,1')
        ->name('api.coupons.claim');
    Route::get('/member/points', MemberPointController::class)->name('api.member.points');
    Route::get('/member/stored-value', MemberStoredValueController::class)->name('api.member.stored-value');
    Route::get('/admin/auth/me', [AdminAuthController::class, 'me'])->name('api.admin.auth.me');
    Route::post('/stores', [StoreManagementController::class, 'store'])->name('api.stores.store');
    Route::get('/store/profile', [StoreManagementController::class, 'show'])->name('api.store.profile.show');
    Route::patch('/store/profile', [StoreManagementController::class, 'update'])->name('api.store.profile.update');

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
    Route::get('/orders/{orderNo}/review', [OrderReviewController::class, 'show'])
        ->name('api.orders.review.show');
    Route::post('/orders/{orderNo}/review', [OrderReviewController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('api.orders.review.store');
    Route::post('/orders/{orderNo}/reorder', [OrderController::class, 'reorder'])
        ->middleware('throttle:20,1')
        ->name('api.orders.reorder');
    Route::get('/orders/{orderNo}/refund-application', [OrderRefundApplicationController::class, 'show'])
        ->name('api.orders.refund-application.show');
    Route::post('/orders/{orderNo}/refund-application', [OrderRefundApplicationController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('api.orders.refund-application.store');

    Route::get('/store/orders', [MerchantOrderController::class, 'index'])->name('api.store.orders.index');
    Route::get('/store/orders/{orderNo}', [MerchantOrderController::class, 'show'])->name('api.store.orders.show');
    Route::post('/store/orders/{orderNo}/accept', [MerchantOrderController::class, 'accept'])->name('api.store.orders.accept');
    Route::post('/store/orders/{orderNo}/ready', [MerchantOrderController::class, 'ready'])->name('api.store.orders.ready');
    Route::post('/store/orders/{orderNo}/complete', [MerchantOrderController::class, 'complete'])->name('api.store.orders.complete');
    Route::post('/store/orders/{orderNo}/verify', OrderPickupController::class)->name('api.store.orders.verify');
    Route::post('/store/orders/{orderNo}/refund', [MerchantOrderController::class, 'refund'])->name('api.store.orders.refund');
    Route::get('/store/refund-applications', [StoreRefundApplicationController::class, 'index'])
        ->name('api.store.refund-applications.index');
    Route::post('/store/refund-applications/{refundApplication}/approve', [StoreRefundApplicationController::class, 'approve'])
        ->name('api.store.refund-applications.approve');
    Route::post('/store/refund-applications/{refundApplication}/reject', [StoreRefundApplicationController::class, 'reject'])
        ->name('api.store.refund-applications.reject');
    Route::get('/store/reviews', [StoreReviewController::class, 'index'])->name('api.store.reviews.index');
    Route::post('/store/reviews/{orderReview}/reply', [StoreReviewController::class, 'reply'])->name('api.store.reviews.reply');

    Route::get('/store/print-jobs', [StorePrintJobController::class, 'index'])->name('api.store.print-jobs.index');
    Route::post('/store/print-jobs/{printJob}/retry', [StorePrintJobController::class, 'retry'])->name('api.store.print-jobs.retry');

    Route::get('/store/staff', [StoreStaffController::class, 'index'])->name('api.store.staff.index');
    Route::post('/store/staff', [StoreStaffController::class, 'store'])->name('api.store.staff.store');
    Route::patch('/store/staff/{storeUser}', [StoreStaffController::class, 'update'])->name('api.store.staff.update');
    Route::delete('/store/staff/{storeUser}', [StoreStaffController::class, 'destroy'])->name('api.store.staff.destroy');
    Route::get('/store/reports', StoreReportController::class)->name('api.store.reports');
    Route::get('/store/coupons', [StoreCouponController::class, 'index'])->name('api.store.coupons.index');
    Route::post('/store/coupons', [StoreCouponController::class, 'store'])->name('api.store.coupons.store');
    Route::patch('/store/coupons/{coupon}', [StoreCouponController::class, 'update'])->name('api.store.coupons.update');
    Route::delete('/store/coupons/{coupon}', [StoreCouponController::class, 'destroy'])->name('api.store.coupons.destroy');
    Route::get('/store/members', StoreMemberController::class)->name('api.store.members.index');
    Route::post('/store/members/points/adjust', StoreMemberPointController::class)->name('api.store.members.points.adjust');
    Route::post('/store/members/stored-value/adjust', StoreMemberStoredValueController::class)->name('api.store.members.stored-value.adjust');

    Route::get('/store/tables', [StoreTableController::class, 'index'])->name('api.store.tables.index');
    Route::post('/store/tables/{table}/clean', [StoreTableController::class, 'clean'])->name('api.store.tables.clean');
    Route::post('/store/tables/{table}/open', [StoreTableController::class, 'open'])->name('api.store.tables.open');
    Route::post('/store/tables/{table}/transfer', [StoreTableController::class, 'transfer'])->name('api.store.tables.transfer');
    Route::post('/store/tables/{table}/merge', [StoreTableController::class, 'merge'])->name('api.store.tables.merge');

    Route::get('/store/dashboard', StoreDashboardController::class)->name('api.store.dashboard');
    Route::post('/store/uploads', [StoreUploadController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('api.store.uploads.store');
    Route::get('/store/shifts/current', [StoreShiftController::class, 'current'])
        ->name('api.store.shifts.current');
    Route::get('/store/shifts', [StoreShiftController::class, 'index'])
        ->name('api.store.shifts.index');
    Route::post('/store/shifts/open', [StoreShiftController::class, 'open'])
        ->name('api.store.shifts.open');
    Route::post('/store/shifts/{storeShift}/close', [StoreShiftController::class, 'close'])
        ->name('api.store.shifts.close');
    Route::get('/store/menu', [StoreMenuController::class, 'show'])->name('api.store.menu.show');
    Route::post('/store/categories', [StoreCategoryController::class, 'store'])->name('api.store.categories.store');
    Route::patch('/store/categories/{category}', [StoreCategoryController::class, 'update'])->name('api.store.categories.update');
    Route::delete('/store/categories/{category}', [StoreCategoryController::class, 'destroy'])->name('api.store.categories.destroy');
    Route::post('/store/dishes', [StoreDishController::class, 'store'])->name('api.store.dishes.store');
    Route::patch('/store/dishes/{dish}', [StoreDishController::class, 'update'])->name('api.store.dishes.update');
    Route::delete('/store/dishes/{dish}', [StoreDishController::class, 'destroy'])->name('api.store.dishes.destroy');
    Route::post('/store/dishes/{dish}/skus', [StoreDishSkuController::class, 'store'])->name('api.store.dishes.skus.store');
    Route::patch('/store/skus/{sku}', [StoreDishSkuController::class, 'update'])->name('api.store.skus.update');
    Route::delete('/store/skus/{sku}', [StoreDishSkuController::class, 'destroy'])->name('api.store.skus.destroy');
});
