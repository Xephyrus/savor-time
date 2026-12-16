<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMenuRequest;
use App\Services\Menu\StoreMenuService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class StoreMenuController extends Controller
{
    public function __construct(private readonly StoreMenuService $menu) {}

    public function show(StoreMenuRequest $request): JsonResponse
    {
        $data = $request->validated();

        return ApiResponse::success(
            $this->menu->show($this->authenticatedUser($request), (int) $data['store_id']),
        );
    }
}
