<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MerchantPrintJobListRequest;
use App\Models\PrintJob;
use App\Services\Printing\MerchantPrintService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class StorePrintJobController extends Controller
{
    public function __construct(private readonly MerchantPrintService $prints) {}

    public function index(MerchantPrintJobListRequest $request): JsonResponse
    {
        return ApiResponse::success(
            $this->prints->list($this->authenticatedUser($request), $request->validated()),
        );
    }

    public function retry(Request $request, PrintJob $printJob): JsonResponse
    {
        return ApiResponse::success(
            $this->prints->retry($this->authenticatedUser($request), $printJob),
            '打印任务已重新排入队列',
        );
    }
}
