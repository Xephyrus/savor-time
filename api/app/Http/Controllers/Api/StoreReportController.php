<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreReportRequest;
use App\Services\Reports\StoreReportService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class StoreReportController extends Controller
{
    public function __invoke(StoreReportRequest $request, StoreReportService $reports): JsonResponse
    {
        return ApiResponse::success(
            $reports->get($this->authenticatedUser($request), $request->validated()),
        );
    }
}
