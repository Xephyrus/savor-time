<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\OrderListRequest;
use App\Http\Requests\ReorderRequest;
use App\Http\Requests\StoreOrderRequest;
use App\Models\User;
use App\Services\Orders\OrderService;
use App\Support\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orders) {}

    public function index(OrderListRequest $request): JsonResponse
    {
        return ApiResponse::success($this->orders->list($this->user($request), $request->validated()));
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        return ApiResponse::success(
            $this->orders->create($this->user($request), $request->validated()),
            '下单成功',
            201,
        );
    }

    public function show(Request $request, string $orderNo): JsonResponse
    {
        return ApiResponse::success($this->orders->detail($this->user($request), $orderNo));
    }

    public function cancel(Request $request, string $orderNo): JsonResponse
    {
        return ApiResponse::success(
            $this->orders->cancel($this->user($request), $orderNo),
            '订单已取消',
        );
    }

    public function reorder(ReorderRequest $request, string $orderNo): JsonResponse
    {
        $data = $request->validated();

        return ApiResponse::success(
            $this->orders->reorder(
                $this->user($request),
                $orderNo,
                isset($data['table_id']) ? (int) $data['table_id'] : null,
            ),
            '已按原订单加入购物车',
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
