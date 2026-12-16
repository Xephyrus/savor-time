<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\StoreRole;
use App\Models\Category;
use App\Models\Dish;
use App\Models\DishSku;
use App\Models\Store;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class StoreMenuControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_staff_can_view_full_menu_including_inactive_items(): void
    {
        [$store, $owner] = $this->makeStaff(StoreRole::Owner);
        $activeCategory = Category::factory()->for($store)->create(['name' => '招牌', 'sort' => 1]);
        Category::factory()->for($store)->create(['name' => '停用分类', 'sort' => 2, 'status' => 0]);
        $activeDish = Dish::factory()->for($store)->for($activeCategory)->create(['name' => '招牌牛肉饭']);
        Dish::factory()->for($store)->for($activeCategory)->create(['name' => '下架菜品', 'status' => 0]);
        DishSku::factory()->for($store)->for($activeDish)->create(['spec_name' => '默认', 'status' => 1]);
        DishSku::factory()->for($store)->for($activeDish)->create(['spec_name' => '停用规格', 'status' => 0]);

        $this->apiActingAs($owner)->getJson('/api/store/menu?store_id='.$store->getKey())
            ->assertOk()
            ->assertJsonPath('data.store.name', $store->name)
            ->assertJsonCount(2, 'data.categories')
            ->assertJsonFragment(['name' => '停用分类', 'status' => 0])
            ->assertJsonFragment(['name' => '下架菜品', 'status' => 0])
            ->assertJsonFragment(['spec_name' => '停用规格', 'status' => 0]);

        [, $kitchen] = $this->makeStaff(StoreRole::Kitchen, $store);
        $this->apiActingAs($kitchen)->getJson('/api/store/menu?store_id='.$store->getKey())
            ->assertForbidden()
            ->assertJsonPath('code', 40300);
    }

    public function test_manager_can_manage_categories_and_menu_cache_is_invalidated(): void
    {
        [$store, $manager] = $this->makeStaff(StoreRole::Manager);
        $this->getJson('/api/menu?store_id='.$store->getKey())
            ->assertOk()
            ->assertJsonCount(0, 'data.categories');

        $created = $this->apiActingAs($manager)->postJson('/api/store/categories', [
            'store_id' => $store->getKey(),
            'name' => '主食',
            'sort' => 1,
            'status' => 1,
        ])->assertCreated()->assertJsonPath('data.name', '主食');
        $categoryId = (int) $created->json('data.id');

        $this->getJson('/api/menu?store_id='.$store->getKey())
            ->assertOk()
            ->assertJsonCount(1, 'data.categories')
            ->assertJsonPath('data.categories.0.name', '主食');

        $this->apiActingAs($manager)->patchJson("/api/store/categories/{$categoryId}", [
            'name' => '主食饭类',
            'sort' => 2,
            'status' => 0,
        ])->assertOk()->assertJsonPath('data.name', '主食饭类')->assertJsonPath('data.status', 0);
        $this->assertDatabaseHas('categories', ['id' => $categoryId, 'name' => '主食饭类', 'status' => 0]);

        $this->apiActingAs($manager)->deleteJson("/api/store/categories/{$categoryId}")
            ->assertOk();
        $this->assertDatabaseMissing('categories', ['id' => $categoryId]);

        $category = Category::factory()->for($store)->create();
        Dish::factory()->for($store)->for($category)->create();
        $this->apiActingAs($manager)->deleteJson("/api/store/categories/{$category->getKey()}")
            ->assertStatus(409)
            ->assertJsonPath('code', 40970);
    }

    public function test_manager_can_manage_dishes_and_skus_with_integrity_guards(): void
    {
        [$store, $manager] = $this->makeStaff(StoreRole::Owner);
        $category = Category::factory()->for($store)->create();

        $created = $this->apiActingAs($manager)->postJson('/api/store/dishes', [
            'store_id' => $store->getKey(),
            'category_id' => $category->getKey(),
            'name' => '红烧牛肉面',
            'description' => '慢炖牛肉汤底',
            'price' => 2800,
            'is_recommend' => true,
            'status' => 1,
            'skus' => [
                ['spec_name' => '大碗', 'price' => 2800, 'stock' => 10],
                ['spec_name' => '小碗', 'price' => 2400, 'stock' => 5],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.name', '红烧牛肉面')
            ->assertJsonPath('data.price', 2800)
            ->assertJsonPath('data.is_recommend', true)
            ->assertJsonCount(2, 'data.skus');
        $dishId = (int) $created->json('data.id');
        $this->assertDatabaseCount('dishes', 1);
        $this->assertDatabaseCount('dish_skus', 2);
        $this->apiActingAs($manager)->patchJson("/api/store/dishes/{$dishId}", [
            'price' => 3000,
            'status' => 0,
            'is_recommend' => false,
        ])->assertOk()
            ->assertJsonPath('data.price', 3000)
            ->assertJsonPath('data.status', 0)
            ->assertJsonPath('data.is_recommend', false);
        $this->assertDatabaseHas('dishes', ['id' => $dishId, 'price' => 3000, 'status' => 0]);

        $extraSku = $this->apiActingAs($manager)->postJson("/api/store/dishes/{$dishId}/skus", [
            'spec_name' => '加面',
            'price' => 500,
            'stock' => 20,
            'sold_out' => true,
        ])->assertCreated()
            ->assertJsonPath('data.spec_name', '加面')
            ->assertJsonPath('data.sold_out', true);
        $extraSkuId = (int) $extraSku->json('data.id');
        $this->apiActingAs($manager)->patchJson("/api/store/skus/{$extraSkuId}", [
            'price' => 600,
            'stock' => 7,
            'sold_out' => false,
        ])->assertOk()
            ->assertJsonPath('data.price', 600)
            ->assertJsonPath('data.sold_out', false);

        $this->apiActingAs($manager)->deleteJson("/api/store/skus/{$extraSkuId}")->assertOk();
        $remainingSku = DishSku::query()->where('dish_id', $dishId)->firstOrFail();
        $this->apiActingAs($manager)->deleteJson("/api/store/skus/{$remainingSku->getKey()}")->assertOk();
        $remainingSku = DishSku::query()->where('dish_id', $dishId)->firstOrFail();
        $this->apiActingAs($manager)->deleteJson("/api/store/skus/{$remainingSku->getKey()}")
            ->assertStatus(409)
            ->assertJsonPath('code', 40971);

        $this->apiActingAs($manager)->deleteJson("/api/store/dishes/{$dishId}")->assertOk();
        $this->assertDatabaseMissing('dishes', ['id' => $dishId]);
        $this->assertDatabaseMissing('dish_skus', ['dish_id' => $dishId]);
    }

    public function test_menu_management_rejects_other_stores_and_invalid_categories(): void
    {
        [$store, $manager] = $this->makeStaff(StoreRole::Manager);
        $otherStore = Store::factory()->create();
        $otherCategory = Category::factory()->for($otherStore)->create();
        $otherDish = Dish::factory()->for($otherStore)->for($otherCategory)->create();

        $this->apiActingAs($manager)->patchJson("/api/store/categories/{$otherCategory->getKey()}", [
            'name' => '越权修改',
        ])->assertNotFound()->assertJsonPath('code', 40400);
        $this->apiActingAs($manager)->patchJson("/api/store/dishes/{$otherDish->getKey()}", [
            'name' => '越权修改',
        ])->assertNotFound()->assertJsonPath('code', 40400);
        $this->apiActingAs($manager)->postJson('/api/store/dishes', [
            'store_id' => $store->getKey(),
            'category_id' => $otherCategory->getKey(),
            'name' => '错店分类菜品',
            'price' => 1000,
            'skus' => [['spec_name' => '默认', 'price' => 1000]],
        ])->assertNotFound()->assertJsonPath('code', 40430);
        $this->assertNotSame('越权修改', $otherDish->fresh()->name);
    }

    /**
     * @return array{0: Store, 1: User}
     */
    private function makeStaff(StoreRole $role, ?Store $store = null): array
    {
        $store ??= Store::factory()->create(['name' => '好食光总店']);
        $user = User::factory()->create();
        StoreUser::factory()->for($store)->for($user)->create(['role' => $role]);

        return [$store, $user];
    }
}
