<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MerchantOrderListRequest;
use App\Models\User;
use App\Services\Orders\MerchantOrderService;
use App\Support\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MerchantOrderController extends Controller
{
    public function __construct(private readonly MerchantOrderService $orders) {}

    public function index(MerchantOrderListRequest $request): JsonResponse
    {
        return ApiResponse::success($this->orders->list($this->user($request), $request->validated()));
    }

    public function show(Request $request, string $orderNo): JsonResponse
    {
        return ApiResponse::success($this->orders->detail($this->user($request), $orderNo));
    }

    public function accept(Request $request, string $orderNo): JsonResponse
    {
        return ApiResponse::success(
            $this->orders->accept($this->user($request), $orderNo),
            '订单已接单',
        );
    }

    public function ready(Request $request, string $orderNo): JsonResponse
    {
        return ApiResponse::success(
            $this->orders->markReady($this->user($request), $orderNo),
            '订单已出餐',
        );
    }

    public function complete(Request $request, string $orderNo): JsonResponse
    {
        return ApiResponse::success(
            $this->orders->complete($this->user($request), $orderNo),
            '订单已完成',
        );
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        return $user;
    }
}
