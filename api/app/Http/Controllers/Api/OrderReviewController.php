<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreateOrderReviewRequest;
use App\Services\Reviews\ReviewService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class OrderReviewController extends Controller
{
    public function __construct(private readonly ReviewService $reviews) {}

    public function show(Request $request, string $orderNo): JsonResponse
    {
        return ApiResponse::success(
            $this->reviews->showForOrder($this->authenticatedUser($request), $orderNo),
        );
    }

    public function store(CreateOrderReviewRequest $request, string $orderNo): JsonResponse
    {
        return ApiResponse::success(
            $this->reviews->create(
                $this->authenticatedUser($request),
                $orderNo,
                $request->validated(),
            ),
            '评价已提交，感谢你的反馈',
            201,
        );
    }
}
