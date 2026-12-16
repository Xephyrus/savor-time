<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDishRequest;
use App\Models\Dish;
use App\Services\Menu\StoreMenuService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class StoreDishController extends Controller
{
    public function __construct(private readonly StoreMenuService $menu) {}

    public function store(StoreDishRequest $request): JsonResponse
    {
        return ApiResponse::success(
            $this->menu->createDish($this->authenticatedUser($request), $request->validated()),
            '菜品已创建',
            201,
        );
    }

    public function update(StoreDishRequest $request, Dish $dish): JsonResponse
    {
        return ApiResponse::success(
            $this->menu->updateDish($this->authenticatedUser($request), $dish, $request->validated()),
            '菜品已更新',
        );
    }

    public function destroy(Request $request, Dish $dish): JsonResponse
    {
        $this->menu->deleteDish($this->authenticatedUser($request), $dish);

        return ApiResponse::success(null, '菜品已删除');
    }
}
