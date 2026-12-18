<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CloseStoreShiftRequest;
use App\Http\Requests\OpenStoreShiftRequest;
use App\Http\Requests\StoreShiftListRequest;
use App\Http\Requests\StoreShiftRequest;
use App\Models\StoreShift;
use App\Services\Operations\ShiftService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class StoreShiftController extends Controller
{
    public function __construct(private readonly ShiftService $shifts) {}

    public function current(StoreShiftRequest $request): JsonResponse
    {
        $data = $request->validated();

        return ApiResponse::success(
            $this->shifts->current($this->authenticatedUser($request), (int) $data['store_id']),
        );
    }

    public function index(StoreShiftListRequest $request): JsonResponse
    {
        return ApiResponse::success(
            $this->shifts->history($this->authenticatedUser($request), $request->validated()),
        );
    }

    public function open(OpenStoreShiftRequest $request): JsonResponse
    {
        return ApiResponse::success(
            $this->shifts->open($this->authenticatedUser($request), $request->validated()),
            '交接班已开始',
            201,
        );
    }

    public function close(CloseStoreShiftRequest $request, StoreShift $storeShift): JsonResponse
    {
        return ApiResponse::success(
            $this->shifts->close(
                $this->authenticatedUser($request),
                (int) $storeShift->getKey(),
                $request->validated(),
            ),
            '交接班已结束',
        );
    }
}
