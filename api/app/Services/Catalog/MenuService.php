<?php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\Enums\ErrorCode;
use App\Exceptions\BizException;
use App\Models\Category;
use App\Models\DiningTable;
use App\Models\Dish;
use App\Models\DishSku;
use App\Models\Store;
use App\Support\Type;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

final class MenuService
{
    /**
     * @return array<string, mixed>
     */
    public function getByContext(?int $storeId, ?string $tableToken): array
    {
        if ($tableToken !== null) {
            $table = DiningTable::query()->where('qr_token', $tableToken)->first();

            if (! $table instanceof DiningTable) {
                throw new BizException(ErrorCode::TableNotFound);
            }

            if ($storeId !== null && (int) $table->store_id !== $storeId) {
                throw new BizException(ErrorCode::TableNotFound);
            }

            return $this->get((int) $table->store_id, $tableToken);
        }

        if ($storeId === null) {
            throw new BizException(ErrorCode::TableNotFound);
        }

        return $this->get($storeId, null);
    }

    /**
     * @return array<string, mixed>
     */
    public function get(int $storeId, ?string $tableToken = null): array
    {
        $store = Store::query()->find($storeId);

        if (! $store instanceof Store || ! $store->isActive()) {
            throw new BizException(ErrorCode::StoreUnavailable);
        }

        $table = null;

        if ($tableToken !== null) {
            $table = DiningTable::query()
                ->where('store_id', $store->getKey())
                ->where('qr_token', $tableToken)
                ->first();

            if (! $table instanceof DiningTable) {
                throw new BizException(ErrorCode::TableNotFound);
            }
        }

        /** @var list<array<string, mixed>> $categories */
        $categories = Cache::remember(
            $this->cacheKey((int) $store->getKey()),
            max(1, (int) config('savor.menu_cache_seconds', 300)),
            function () use ($store): array {
                /** @var EloquentCollection<int, Category> $categoryModels */
                $categoryModels = Category::query()
                    ->where('store_id', $store->getKey())
                    ->where('status', 1)
                    ->orderBy('sort')
                    ->orderBy('id')
                    ->get();

                /** @var Collection<int|string, EloquentCollection<int, Dish>> $dishesByCategory */
                $dishesByCategory = Dish::query()
                    ->where('store_id', $store->getKey())
                    ->where('status', 1)
                    ->with([
                        'skus' => static function ($query): void {
                            $query->where('status', 1)->orderBy('id');
                        },
                    ])
                    ->orderBy('sort')
                    ->orderBy('id')
                    ->get()
                    ->groupBy('category_id');

                return $categoryModels->map(static function (mixed $category) use ($dishesByCategory): array {
                    $category = Type::as($category, Category::class);

                    /** @var EloquentCollection<int, Dish> $dishes */
                    $dishes = $dishesByCategory->get($category->getKey(), new EloquentCollection);

                    return [
                        'id' => $category->getKey(),
                        'name' => $category->name,
                        'sort' => $category->sort,
                        'dishes' => $dishes->map(static function (mixed $dish): array {
                            $dish = Type::as($dish, Dish::class);

                            return [
                                'id' => $dish->getKey(),
                                'name' => $dish->name,
                                'description' => $dish->description,
                                'cover_url' => $dish->cover_url,
                                'price' => $dish->price,
                                'is_recommend' => (bool) $dish->is_recommend,
                                'skus' => $dish->skus->map(static function (mixed $sku): array {
                                    $sku = Type::as($sku, DishSku::class);

                                    return [
                                        'id' => $sku->getKey(),
                                        'spec_name' => $sku->spec_name,
                                        'price' => $sku->price,
                                        'stock' => $sku->stock,
                                        'sold_out' => (bool) $sku->sold_out,
                                        'available' => $sku->isAvailable(),
                                    ];
                                })->values()->all(),
                            ];
                        })->values()->all(),
                    ];
                })->values()->all();
            },
        );

        return [
            'store' => [
                'id' => $store->getKey(),
                'name' => $store->name,
                'address' => $store->address,
                'contact_phone' => $store->contact_phone,
                'banner_url' => $store->banner_url,
                'business_hours' => $this->formatBusinessHours($store->business_hours),
            ],
            'table' => $table instanceof DiningTable ? [
                'id' => $table->getKey(),
                'table_no' => $table->table_no,
                'area_name' => $table->area_name,
                'status' => $table->status->value,
                'status_label' => $table->status->label(),
            ] : null,
            'categories' => $categories,
        ];
    }

    public function forget(int $storeId): void
    {
        Cache::forget($this->cacheKey($storeId));
    }

    private function formatBusinessHours(mixed $hours): ?string
    {
        if (! is_array($hours)) {
            return is_string($hours) && $hours !== '' ? $hours : null;
        }

        $open = $hours['open'] ?? null;
        $close = $hours['close'] ?? null;

        return is_string($open) && $open !== '' && is_string($close) && $close !== ''
            ? "{$open} - {$close}"
            : null;
    }

    private function cacheKey(int $storeId): string
    {
        return "menu:store:{$storeId}";
    }
}
