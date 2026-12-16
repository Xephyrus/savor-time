<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDishSkuRequest;
use App\Models\Dish;
use App\Models\DishSku;
use App\Services\Menu\StoreMenuService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class StoreDishSkuController extends Controller
{
    public function __construct(private readonly StoreMenuService $menu) {}

    public function store(StoreDishSkuRequest $request, Dish $dish): JsonResponse
    {
        return ApiResponse::success(
            $this->menu->createSku($this->authenticatedUser($request), $dish, $request->validated()),
            '规格已创建',
            201,
        );
    }

    public function update(StoreDishSkuRequest $request, DishSku $sku): JsonResponse
    {
        return ApiResponse::success(
            $this->menu->updateSku($this->authenticatedUser($request), $sku, $request->validated()),
            '规格已更新',
        );
    }

    public function destroy(Request $request, DishSku $sku): JsonResponse
    {
        $this->menu->deleteSku($this->authenticatedUser($request), $sku);

        return ApiResponse::success(null, '规格已删除');
    }
}
