<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MenuRequest;
use App\Services\Catalog\MenuService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class MenuController extends Controller
{
    public function __construct(private readonly MenuService $menu) {}

    public function __invoke(MenuRequest $request): JsonResponse
    {
        $data = $request->validated();
        $storeId = isset($data['store_id']) ? (int) $data['store_id'] : null;
        $tableToken = isset($data['table_token']) ? (string) $data['table_token'] : null;

        return ApiResponse::success(
            $this->menu->getByContext($storeId, $tableToken),
        );
    }
}
