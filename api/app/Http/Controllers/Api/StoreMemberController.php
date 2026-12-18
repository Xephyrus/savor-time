<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMemberListRequest;
use App\Services\Marketing\MemberStoredValueService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class StoreMemberController extends Controller
{
    public function __construct(private readonly MemberStoredValueService $members) {}

    public function __invoke(StoreMemberListRequest $request): JsonResponse
    {
        return ApiResponse::success(
            $this->members->members($this->authenticatedUser($request), $request->validated()),
        );
    }
}
