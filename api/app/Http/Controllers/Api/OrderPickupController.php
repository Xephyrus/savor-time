<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\VerifyPickupRequest;
use App\Services\Orders\MerchantOrderService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class OrderPickupController extends Controller
{
    public function __invoke(
        VerifyPickupRequest $request,
        string $orderNo,
        MerchantOrderService $orders,
    ): JsonResponse {
        $data = $request->validated();

        return ApiResponse::success(
            $orders->verifyPickup(
                $this->authenticatedUser($request),
                $orderNo,
                (string) $data['pickup_code'],
            ),
            '取餐码核销成功',
        );
    }
}
