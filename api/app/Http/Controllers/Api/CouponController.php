<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MyCouponListRequest;
use App\Http\Requests\StoreCouponListRequest;
use App\Models\Coupon;
use App\Services\Marketing\CouponService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CouponController extends Controller
{
    public function __construct(private readonly CouponService $coupons) {}

    public function index(StoreCouponListRequest $request): JsonResponse
    {
        $data = $request->validated();

        return ApiResponse::success($this->coupons->available((int) $data['store_id']));
    }

    public function mine(MyCouponListRequest $request): JsonResponse
    {
        return ApiResponse::success(
            $this->coupons->mine($this->authenticatedUser($request), $request->validated()),
        );
    }

    public function claim(Request $request, Coupon $coupon): JsonResponse
    {
        return ApiResponse::success(
            $this->coupons->claim($this->authenticatedUser($request), $coupon),
            '优惠券领取成功',
            201,
        );
    }
}
