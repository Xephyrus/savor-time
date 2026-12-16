<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCouponListRequest;
use App\Http\Requests\StoreCouponRequest;
use App\Http\Requests\UpdateStoreCouponRequest;
use App\Models\Coupon;
use App\Services\Marketing\CouponService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class StoreCouponController extends Controller
{
    public function __construct(private readonly CouponService $coupons) {}

    public function index(StoreCouponListRequest $request): JsonResponse
    {
        return ApiResponse::success(
            $this->coupons->storeList($this->authenticatedUser($request), $request->validated()),
        );
    }

    public function store(StoreCouponRequest $request): JsonResponse
    {
        return ApiResponse::success(
            $this->coupons->create($this->authenticatedUser($request), $request->validated()),
            '优惠券已创建',
            201,
        );
    }

    public function update(UpdateStoreCouponRequest $request, Coupon $coupon): JsonResponse
    {
        return ApiResponse::success(
            $this->coupons->update($this->authenticatedUser($request), $coupon, $request->validated()),
            '优惠券已更新',
        );
    }

    public function destroy(Request $request, Coupon $coupon): JsonResponse
    {
        $this->coupons->delete($this->authenticatedUser($request), $coupon);

        return ApiResponse::success(null, '优惠券已删除');
    }
}
