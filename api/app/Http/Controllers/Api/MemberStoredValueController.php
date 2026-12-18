<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MemberStoredValueRequest;
use App\Services\Marketing\MemberStoredValueService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class MemberStoredValueController extends Controller
{
    public function __invoke(MemberStoredValueRequest $request, MemberStoredValueService $wallet): JsonResponse
    {
        $data = $request->validated();

        return ApiResponse::success(
            $wallet->summary($this->authenticatedUser($request), (int) $data['store_id']),
        );
    }
}
