<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReplyOrderReviewRequest;
use App\Http\Requests\StoreReviewListRequest;
use App\Models\OrderReview;
use App\Services\Reviews\ReviewService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class StoreReviewController extends Controller
{
    public function __construct(private readonly ReviewService $reviews) {}

    public function index(StoreReviewListRequest $request): JsonResponse
    {
        return ApiResponse::success(
            $this->reviews->storeList($this->authenticatedUser($request), $request->validated()),
        );
    }

    public function reply(ReplyOrderReviewRequest $request, OrderReview $orderReview): JsonResponse
    {
        return ApiResponse::success(
            $this->reviews->reply(
                $this->authenticatedUser($request),
                $orderReview,
                $request->validated(),
            ),
            '评价回复已保存',
        );
    }
}
