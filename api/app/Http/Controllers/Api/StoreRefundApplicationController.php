<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RejectOrderRefundApplicationRequest;
use App\Http\Requests\StoreRefundApplicationListRequest;
use App\Models\OrderRefundApplication;
use App\Services\Orders\RefundApplicationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class StoreRefundApplicationController extends Controller
{
    public function __construct(private readonly RefundApplicationService $applications) {}

    public function index(StoreRefundApplicationListRequest $request): JsonResponse
    {
        return ApiResponse::success(
            $this->applications->storeList($this->authenticatedUser($request), $request->validated()),
        );
    }

    public function approve(Request $request, OrderRefundApplication $refundApplication): JsonResponse
    {
        return ApiResponse::success(
            $this->applications->approve(
                $this->authenticatedUser($request),
                (int) $refundApplication->getKey(),
            ),
            '已同意退款申请',
        );
    }

    public function reject(
        RejectOrderRefundApplicationRequest $request,
        OrderRefundApplication $refundApplication,
    ): JsonResponse {
        $data = $request->validated();

        return ApiResponse::success(
            $this->applications->reject(
                $this->authenticatedUser($request),
                (int) $refundApplication->getKey(),
                (string) $data['note'],
            ),
            '已拒绝退款申请',
        );
    }
}
