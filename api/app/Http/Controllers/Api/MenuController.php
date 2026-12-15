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

        return ApiResponse::success(
            $this->menu->get((int) $data['store_id'], $data['table_token'] ?? null),
        );
    }
}
