<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCategoryRequest;
use App\Models\Category;
use App\Services\Menu\StoreMenuService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class StoreCategoryController extends Controller
{
    public function __construct(private readonly StoreMenuService $menu) {}

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        return ApiResponse::success(
            $this->menu->createCategory($this->authenticatedUser($request), $request->validated()),
            '分类已创建',
            201,
        );
    }

    public function update(StoreCategoryRequest $request, Category $category): JsonResponse
    {
        return ApiResponse::success(
            $this->menu->updateCategory($this->authenticatedUser($request), $category, $request->validated()),
            '分类已更新',
        );
    }

    public function destroy(Request $request, Category $category): JsonResponse
    {
        $this->menu->deleteCategory($this->authenticatedUser($request), $category);

        return ApiResponse::success(null, '分类已删除');
    }
}
