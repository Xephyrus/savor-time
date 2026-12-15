<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\ErrorCode;
use App\Exceptions\BizException;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateCartItemRequest;
use App\Models\DiningTable;
use App\Models\DishSku;
use App\Models\Store;
use App\Models\User;
use App\Services\Cart\CartService;
use App\Support\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CartController extends Controller
{
    public function __construct(private readonly CartService $cart) {}

    public function show(Request $request, Store $store): JsonResponse
    {
        return ApiResponse::success(
            $this->cart->summary($this->user($request), $store, $this->resolveTable($request, $store)),
        );
    }

    public function updateItem(UpdateCartItemRequest $request, Store $store, DishSku $sku): JsonResponse
    {
        $data = $request->validated();
        $table = $this->resolveTable($request, $store, isset($data['table_id']) ? (int) $data['table_id'] : null);

        return ApiResponse::success(
            $this->cart->putItem(
                $this->user($request),
                $store,
                $table,
                $sku,
                (int) $data['quantity'],
            ),
            '购物车已更新',
        );
    }

    public function destroyItem(Request $request, Store $store, DishSku $sku): JsonResponse
    {
        $summary = $this->cart->removeItem(
            $this->user($request),
            $store,
            $this->resolveTable($request, $store),
            (int) $sku->getKey(),
        );

        return ApiResponse::success($summary, '商品已从购物车移除');
    }

    public function clear(Request $request, Store $store): JsonResponse
    {
        $table = $this->resolveTable($request, $store);
        $this->cart->clear($this->user($request), $store, $table);

        return ApiResponse::success(
            $this->cart->summary($this->user($request), $store, $table),
            '购物车已清空',
        );
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        return $user;
    }

    private function resolveTable(Request $request, Store $store, ?int $tableId = null): ?DiningTable
    {
        if ($tableId === null) {
            $query = $request->validate([
                'table_id' => ['nullable', 'integer', 'min:1'],
            ]);
            $tableId = isset($query['table_id']) ? (int) $query['table_id'] : null;
        }

        if ($tableId === null) {
            return null;
        }

        $table = DiningTable::query()
            ->whereKey($tableId)
            ->where('store_id', $store->getKey())
            ->first();

        if (! $table instanceof DiningTable) {
            throw new BizException(ErrorCode::TableNotFound);
        }

        return $table;
    }
}
