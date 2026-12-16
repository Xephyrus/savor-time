<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreateStoreRequest;
use App\Http\Requests\StoreProfileRequest;
use App\Http\Requests\UpdateStoreProfileRequest;
use App\Services\Admin\StoreManagementService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class StoreManagementController extends Controller
{
    public function __construct(private readonly StoreManagementService $stores) {}

    public function store(CreateStoreRequest $request): JsonResponse
    {
        return ApiResponse::success(
            $this->stores->create($this->authenticatedUser($request), $request->validated()),
            '门店已创建',
            201,
        );
    }

    public function show(StoreProfileRequest $request): JsonResponse
    {
        $data = $request->validated();

        return ApiResponse::success(
            $this->stores->show($this->authenticatedUser($request), (int) $data['store_id']),
        );
    }

    public function update(UpdateStoreProfileRequest $request): JsonResponse
    {
        $data = $request->validated();

        return ApiResponse::success(
            $this->stores->update(
                $this->authenticatedUser($request),
                (int) $data['store_id'],
                $data,
            ),
            '门店资料已更新',
        );
    }
}
