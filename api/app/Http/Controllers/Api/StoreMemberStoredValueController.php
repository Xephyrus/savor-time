<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdjustMemberStoredValueRequest;
use App\Services\Marketing\MemberStoredValueService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class StoreMemberStoredValueController extends Controller
{
    public function __invoke(AdjustMemberStoredValueRequest $request, MemberStoredValueService $wallet): JsonResponse
    {
        return ApiResponse::success(
            $wallet->adjustByStaff($this->authenticatedUser($request), $request->validated()),
            '会员储值已调整',
        );
    }
}
