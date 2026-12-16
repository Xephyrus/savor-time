<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDashboardRequest;
use App\Services\Reports\StoreDashboardService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class StoreDashboardController extends Controller
{
    public function __invoke(StoreDashboardRequest $request, StoreDashboardService $dashboard): JsonResponse
    {
        $data = $request->validated();

        return ApiResponse::success(
            $dashboard->get($this->authenticatedUser($request), (int) $data['store_id']),
        );
    }
}
