<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreStaffListRequest;
use App\Http\Requests\StoreStaffRequest;
use App\Http\Requests\UpdateStoreStaffRequest;
use App\Models\StoreUser;
use App\Services\Admin\StaffService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class StoreStaffController extends Controller
{
    public function __construct(private readonly StaffService $staff) {}

    public function index(StoreStaffListRequest $request): JsonResponse
    {
        $data = $request->validated();

        return ApiResponse::success(
            $this->staff->list($this->authenticatedUser($request), (int) $data['store_id']),
        );
    }

    public function store(StoreStaffRequest $request): JsonResponse
    {
        return ApiResponse::success(
            $this->staff->create($this->authenticatedUser($request), $request->validated()),
            '员工已创建',
            201,
        );
    }

    public function update(UpdateStoreStaffRequest $request, StoreUser $storeUser): JsonResponse
    {
        return ApiResponse::success(
            $this->staff->update($this->authenticatedUser($request), $storeUser, $request->validated()),
            '员工权限已更新',
        );
    }

    public function destroy(Request $request, StoreUser $storeUser): JsonResponse
    {
        $this->staff->delete($this->authenticatedUser($request), $storeUser);

        return ApiResponse::success(null, '员工已移除');
    }
}
