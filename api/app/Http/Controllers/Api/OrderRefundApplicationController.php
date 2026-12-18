<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ApplyOrderRefundApplicationRequest;
use App\Services\Orders\RefundApplicationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class OrderRefundApplicationController extends Controller
{
    public function __construct(private readonly RefundApplicationService $applications) {}

    public function show(Request $request, string $orderNo): JsonResponse
    {
        return ApiResponse::success(
            $this->applications->latestForOrder($this->authenticatedUser($request), $orderNo),
        );
    }

    public function store(ApplyOrderRefundApplicationRequest $request, string $orderNo): JsonResponse
    {
        $data = $request->validated();

        return ApiResponse::success(
            $this->applications->submit(
                $this->authenticatedUser($request),
                $orderNo,
                (string) $data['reason'],
            ),
            '退款申请已提交，请等待门店审核',
            201,
        );
    }
}
