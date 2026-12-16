<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MemberPointsRequest;
use App\Services\Marketing\MemberPointService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class MemberPointController extends Controller
{
    public function __invoke(MemberPointsRequest $request, MemberPointService $points): JsonResponse
    {
        $data = $request->validated();

        return ApiResponse::success(
            $points->summary($this->authenticatedUser($request), (int) $data['store_id']),
        );
    }
}
