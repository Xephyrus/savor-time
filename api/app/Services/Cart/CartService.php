<?php

declare(strict_types=1);

namespace App\Services\Cart;

use App\Enums\ErrorCode;
use App\Exceptions\BizException;
use App\Models\DiningTable;
use App\Models\Dish;
use App\Models\DishSku;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

final class CartService
{
    /**
     * @return array<string, mixed>
     */
    public function summary(User $user, Store $store, ?DiningTable $table = null): array
    {
        $this->assertContext($store, $table);
        $cart = $this->read($user, $store, $table);
        $items = [];
        $totalAmount = 0;
        $totalQuantity = 0;
        $canCheckout = $cart !== [];

        if ($cart !== []) {
            $skus = DishSku::query()
                ->whereIn('id', array_map('intval', array_keys($cart)))
                ->with('dish')
                ->get()
                ->keyBy('id');

            foreach ($cart as $skuId => $quantity) {
                $sku = $skus->get((int) $skuId);

                if (! $sku instanceof DishSku) {
                    $canCheckout = false;

                    continue;
                }

                $available = $sku->store_id === $store->getKey()
                    && $sku->isAvailable()
                    && $sku->dish instanceof Dish
                    && $sku->dish->status === 1
                    && $sku->dish->store_id === $store->getKey()
                    && ($sku->stock === -1 || $sku->stock >= $quantity);

                $canCheckout = $canCheckout && $available;
                $amount = $sku->price * $quantity;
                $totalAmount += $amount;
                $totalQuantity += $quantity;

                $items[] = [
                    'sku_id' => $sku->getKey(),
                    'dish_id' => $sku->dish_id,
                    'dish_name' => $sku->dish->name,
                    'spec_name' => $sku->spec_name,
                    'unit_price' => $sku->price,
                    'quantity' => $quantity,
                    'amount' => $amount,
                    'stock' => $sku->stock,
                    'sold_out' => (bool) $sku->sold_out,
                    'available' => $available,
                ];
            }
        }

        return [
            'store_id' => $store->getKey(),
            'table_id' => $table?->getKey(),
            'items' => $items,
            'total_amount' => $totalAmount,
            'total_quantity' => $totalQuantity,
            'can_checkout' => $canCheckout,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function putItem(
        User $user,
        Store $store,
        ?DiningTable $table,
        DishSku $sku,
        int $quantity,
    ): array {
        $this->assertContext($store, $table);
        $dish = $sku->dish;

        if (
            ! $dish instanceof Dish
            || $sku->store_id !== $store->getKey()
            || $sku->status !== 1
            || $sku->sold_out !== 0
            || $dish->store_id !== $store->getKey()
            || $dish->status !== 1
        ) {
            throw new BizException(ErrorCode::SkuUnavailable);
        }

        if ($sku->stock >= 0 && $quantity > $sku->stock) {
            throw new BizException(ErrorCode::OutOfStock);
        }

        $cart = $this->read($user, $store, $table);
        $cart[(string) $sku->getKey()] = $quantity;
        $this->write($user, $store, $table, $cart);

        return $this->summary($user, $store, $table);
    }

    /**
     * @return array<string, mixed>
     */
    public function removeItem(User $user, Store $store, ?DiningTable $table, int $skuId): array
    {
        $cart = $this->read($user, $store, $table);
        unset($cart[(string) $skuId]);
        $this->write($user, $store, $table, $cart);

        return $this->summary($user, $store, $table);
    }

    public function clear(User $user, Store $store, ?DiningTable $table): void
    {
        Cache::forget($this->cacheKey($user, $store, $table));
    }

    /**
     * @return array<string, int>
     */
    public function quantities(User $user, Store $store, ?DiningTable $table): array
    {
        return $this->read($user, $store, $table);
    }

    public function assertContext(Store $store, ?DiningTable $table): void
    {
        if (! $store->isActive()) {
            throw new BizException(ErrorCode::StoreUnavailable);
        }

        if ($table !== null && $table->store_id !== $store->getKey()) {
            throw new BizException(ErrorCode::TableNotFound);
        }
    }

    /**
     * @return array<string, int>
     */
    private function read(User $user, Store $store, ?DiningTable $table): array
    {
        $value = Cache::get($this->cacheKey($user, $store, $table), []);

        if (! is_array($value)) {
            return [];
        }

        $cart = [];

        foreach ($value as $skuId => $quantity) {
            if (is_numeric($skuId) && is_numeric($quantity) && (int) $quantity > 0) {
                $cart[(string) $skuId] = (int) $quantity;
            }
        }

        return $cart;
    }

    /**
     * @param  array<string, int>  $cart
     */
    private function write(User $user, Store $store, ?DiningTable $table, array $cart): void
    {
        $key = $this->cacheKey($user, $store, $table);

        if ($cart === []) {
            Cache::forget($key);

            return;
        }

        Cache::put(
            $key,
            $cart,
            now()->addMinutes(max(1, (int) config('savor.cart.ttl_minutes', 120))),
        );
    }

    private function cacheKey(User $user, Store $store, ?DiningTable $table): string
    {
        return sprintf('cart:%d:%d:%d', $store->getKey(), $table?->getKey() ?? 0, $user->getKey());
    }
}
