<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdjustMemberPointsRequest;
use App\Services\Marketing\MemberPointService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class StoreMemberPointController extends Controller
{
    public function __invoke(AdjustMemberPointsRequest $request, MemberPointService $points): JsonResponse
    {
        return ApiResponse::success(
            $points->adjustByStaff(
                $this->authenticatedUser($request),
                $request->validated(),
            ),
            '会员积分已调整',
        );
    }
}
