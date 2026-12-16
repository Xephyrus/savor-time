<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Models\Category;
use App\Models\DiningTable;
use App\Models\Dish;
use App\Models\DishSku;
use App\Models\Store;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class MenuControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_returns_active_menu_and_resolves_table_by_token(): void
    {
        $store = Store::factory()->create(['name' => '好食光门店']);
        $table = DiningTable::factory()->for($store)->create([
            'table_no' => 'A01',
            'qr_token' => str_repeat('a', 32),
        ]);
        $category = Category::factory()->for($store)->create(['name' => '招牌', 'sort' => 2]);
        Category::factory()->for($store)->create(['name' => '停用分类', 'status' => 0]);
        $dish = Dish::factory()->for($store)->for($category)->create([
            'name' => '招牌牛肉饭',
            'price' => 1800,
        ]);
        Dish::factory()->for($store)->for($category)->create(['name' => '下架菜品', 'status' => 0]);
        DishSku::factory()->for($store)->for($dish)->create([
            'spec_name' => '默认',
            'price' => 1800,
            'stock' => 10,
            'sold_out' => 0,
        ]);
        DishSku::factory()->for($store)->for($dish)->create([
            'spec_name' => '小份',
            'price' => 1500,
            'stock' => 0,
            'sold_out' => 1,
        ]);

        $response = $this->getJson('/api/menu?store_id='.$store->getKey().'&table_token='.$table->qr_token);

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.store.id', $store->getKey())
            ->assertJsonPath('data.store.name', '好食光门店')
            ->assertJsonPath('data.table.id', $table->getKey())
            ->assertJsonPath('data.table.table_no', 'A01')
            ->assertJsonCount(1, 'data.categories')
            ->assertJsonPath('data.categories.0.name', '招牌')
            ->assertJsonCount(1, 'data.categories.0.dishes')
            ->assertJsonPath('data.categories.0.dishes.0.name', '招牌牛肉饭')
            ->assertJsonCount(2, 'data.categories.0.dishes.0.skus')
            ->assertJsonPath('data.categories.0.dishes.0.skus.0.available', true)
            ->assertJsonPath('data.categories.0.dishes.0.skus.1.available', false)
            ->assertJsonPath('data.categories.0.dishes.0.skus.1.sold_out', true);
    }

    public function test_rejects_unknown_table_token_with_40420(): void
    {
        $store = Store::factory()->create();

        $this->getJson('/api/menu?store_id='.$store->getKey().'&table_token='.str_repeat('b', 32))
            ->assertNotFound()
            ->assertJsonPath('code', 40420)
            ->assertJsonPath('message', '桌台不存在或桌码无效');
    }

    public function test_resolves_store_from_table_token_alone(): void
    {
        $store = Store::factory()->create(['name' => '扫码门店']);
        $table = DiningTable::factory()->for($store)->create([
            'table_no' => 'B02',
            'qr_token' => str_repeat('c', 32),
        ]);

        $this->getJson('/api/menu?table_token='.$table->qr_token)
            ->assertOk()
            ->assertJsonPath('data.store.id', $store->getKey())
            ->assertJsonPath('data.table.id', $table->getKey())
            ->assertJsonPath('data.table.table_no', 'B02');
    }

    public function test_rejects_table_token_for_another_store(): void
    {
        $store = Store::factory()->create();
        $otherStore = Store::factory()->create();
        $table = DiningTable::factory()->for($otherStore)->create([
            'qr_token' => str_repeat('d', 32),
        ]);

        $this->getJson('/api/menu?store_id='.$store->getKey().'&table_token='.$table->qr_token)
            ->assertNotFound()
            ->assertJsonPath('code', 40420);
    }

    public function test_rejects_an_inactive_store_with_40410(): void
    {
        $store = Store::factory()->inactive()->create();

        $this->getJson('/api/menu?store_id='.$store->getKey())
            ->assertNotFound()
            ->assertJsonPath('code', 40410)
            ->assertJsonPath('message', '门店不存在或已停业');
    }

    public function test_requires_a_store_id(): void
    {
        $this->getJson('/api/menu')
            ->assertStatus(422)
            ->assertJsonPath('code', 42200)
            ->assertJsonStructure(['data' => ['errors' => ['store_id']]]);
    }
}
