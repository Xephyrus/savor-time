<?php

declare(strict_types=1);

namespace App\Services\Menu;

use App\Enums\ErrorCode;
use App\Enums\StorePermission;
use App\Exceptions\BizException;
use App\Models\Category;
use App\Models\Dish;
use App\Models\DishSku;
use App\Models\Store;
use App\Models\User;
use App\Services\Admin\StoreAccessService;
use App\Services\Catalog\MenuService;
use App\Support\Type;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class StoreMenuService
{
    public function __construct(
        private readonly StoreAccessService $access,
        private readonly MenuService $publicMenu,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function show(User $user, int $storeId): array
    {
        $this->access->authorize($user, $storeId, StorePermission::MenuManage);
        $store = Store::query()->find($storeId);

        if (! $store instanceof Store) {
            throw new BizException(ErrorCode::StoreUnavailable);
        }

        $categories = Category::query()
            ->where('store_id', $storeId)
            ->orderBy('sort')
            ->orderBy('id')
            ->get();
        $dishesByCategory = Dish::query()
            ->where('store_id', $storeId)
            ->with(['skus' => static function ($query): void {
                $query->orderBy('id');
            }])
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->groupBy('category_id');

        return [
            'store' => ['id' => $store->getKey(), 'name' => $store->name],
            'categories' => $categories->map(function (mixed $category) use ($dishesByCategory): array {
                $category = Type::as($category, Category::class);
                $dishes = $dishesByCategory->get($category->getKey(), collect());

                return [
                    ...$this->presentCategory($category),
                    'dishes' => $dishes->map(
                        fn (mixed $dish): array => $this->presentDish(Type::as($dish, Dish::class))
                    )->values()->all(),
                ];
            })->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createCategory(User $user, array $data): array
    {
        $storeId = (int) $data['store_id'];
        $this->access->authorize($user, $storeId, StorePermission::MenuManage);
        $category = Category::query()->create([
            'store_id' => $storeId,
            'name' => $data['name'],
            'sort' => (int) ($data['sort'] ?? 0),
            'status' => (int) ($data['status'] ?? 1),
        ]);
        $this->publicMenu->forget($storeId);

        return $this->presentCategory($category);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateCategory(User $user, Category $category, array $data): array
    {
        $this->access->authorize($user, $category->store_id, StorePermission::MenuManage);
        $category->fill(Arr::only($data, ['name', 'sort', 'status']));
        $category->save();
        $this->publicMenu->forget($category->store_id);

        return $this->presentCategory($category);
    }

    public function deleteCategory(User $user, Category $category): void
    {
        $this->access->authorize($user, $category->store_id, StorePermission::MenuManage);

        if (Dish::query()->where('category_id', $category->getKey())->exists()) {
            throw new BizException(ErrorCode::CategoryHasDishes);
        }

        $storeId = (int) $category->store_id;
        $category->delete();
        $this->publicMenu->forget($storeId);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createDish(User $user, array $data): array
    {
        $storeId = (int) $data['store_id'];
        $this->access->authorize($user, $storeId, StorePermission::MenuManage);
        $category = $this->findCategoryForStore($storeId, (int) $data['category_id']);
        $skuRows = $data['skus'];

        $dish = DB::transaction(function () use ($storeId, $category, $data, $skuRows): Dish {
            $dish = Dish::query()->create([
                'store_id' => $storeId,
                'category_id' => $category->getKey(),
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'cover_url' => $data['cover_url'] ?? null,
                'price' => (int) $data['price'],
                'is_recommend' => ! empty($data['is_recommend']) ? 1 : 0,
                'status' => (int) ($data['status'] ?? 1),
                'sort' => (int) ($data['sort'] ?? 0),
            ]);

            foreach ($skuRows as $row) {
                $dish->skus()->create([
                    'store_id' => $storeId,
                    'spec_name' => $row['spec_name'],
                    'price' => (int) $row['price'],
                    'stock' => (int) ($row['stock'] ?? -1),
                    'sold_out' => ! empty($row['sold_out']) ? 1 : 0,
                    'status' => (int) ($row['status'] ?? 1),
                    'version' => 0,
                ]);
            }

            return $dish->load('skus');
        });
        $this->publicMenu->forget($storeId);

        return $this->presentDish($dish);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateDish(User $user, Dish $dish, array $data): array
    {
        $this->access->authorize($user, $dish->store_id, StorePermission::MenuManage);

        if (isset($data['category_id'])) {
            $this->findCategoryForStore((int) $dish->store_id, (int) $data['category_id']);
        }

        $dish->fill(Arr::only($data, [
            'category_id',
            'name',
            'description',
            'cover_url',
            'price',
            'is_recommend',
            'status',
            'sort',
        ]));
        $dish->save();
        $this->publicMenu->forget($dish->store_id);

        return $this->presentDish($dish->load('skus'));
    }

    public function deleteDish(User $user, Dish $dish): void
    {
        $this->access->authorize($user, $dish->store_id, StorePermission::MenuManage);
        $storeId = (int) $dish->store_id;

        DB::transaction(function () use ($dish): void {
            DishSku::query()->where('dish_id', $dish->getKey())->delete();
            $dish->delete();
        });
        $this->publicMenu->forget($storeId);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createSku(User $user, Dish $dish, array $data): array
    {
        $this->access->authorize($user, $dish->store_id, StorePermission::MenuManage);
        $sku = $dish->skus()->create([
            'store_id' => $dish->store_id,
            'spec_name' => $data['spec_name'],
            'price' => (int) $data['price'],
            'stock' => (int) ($data['stock'] ?? -1),
            'sold_out' => ! empty($data['sold_out']) ? 1 : 0,
            'status' => (int) ($data['status'] ?? 1),
            'version' => 0,
        ]);
        $this->publicMenu->forget($dish->store_id);

        return $this->presentSku($sku);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updateSku(User $user, DishSku $sku, array $data): array
    {
        $this->access->authorize($user, $sku->store_id, StorePermission::MenuManage);
        $sku->fill(Arr::only($data, ['spec_name', 'price', 'stock', 'sold_out', 'status']));
        $sku->save();
        $this->publicMenu->forget($sku->store_id);

        return $this->presentSku($sku);
    }

    public function deleteSku(User $user, DishSku $sku): void
    {
        $this->access->authorize($user, $sku->store_id, StorePermission::MenuManage);

        if (DishSku::query()->where('dish_id', $sku->dish_id)->count() <= 1) {
            throw new BizException(ErrorCode::LastSkuCannotDelete);
        }

        $storeId = (int) $sku->store_id;
        $sku->delete();
        $this->publicMenu->forget($storeId);
    }

    private function findCategoryForStore(int $storeId, int $categoryId): Category
    {
        $category = Category::query()
            ->whereKey($categoryId)
            ->where('store_id', $storeId)
            ->first();

        if (! $category instanceof Category) {
            throw new BizException(ErrorCode::CategoryNotFound);
        }

        return $category;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentCategory(Category $category): array
    {
        return [
            'id' => $category->getKey(),
            'store_id' => $category->store_id,
            'name' => $category->name,
            'sort' => $category->sort,
            'status' => $category->status,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentDish(Dish $dish): array
    {
        $dish->loadMissing('skus');

        return [
            'id' => $dish->getKey(),
            'store_id' => $dish->store_id,
            'category_id' => $dish->category_id,
            'name' => $dish->name,
            'description' => $dish->description,
            'cover_url' => $dish->cover_url,
            'price' => $dish->price,
            'is_recommend' => (bool) $dish->is_recommend,
            'status' => $dish->status,
            'sort' => $dish->sort,
            'skus' => $dish->skus->map(
                fn (mixed $sku): array => $this->presentSku(Type::as($sku, DishSku::class))
            )->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentSku(DishSku $sku): array
    {
        return [
            'id' => $sku->getKey(),
            'dish_id' => $sku->dish_id,
            'spec_name' => $sku->spec_name,
            'price' => $sku->price,
            'stock' => $sku->stock,
            'sold_out' => (bool) $sku->sold_out,
            'status' => $sku->status,
            'version' => $sku->version,
        ];
    }
}
