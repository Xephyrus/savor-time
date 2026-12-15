<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Models\Category;
use App\Models\DiningTable;
use App\Models\Dish;
use App\Models\DishSku;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class CartControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guest_cannot_access_a_cart(): void
    {
        $store = Store::factory()->create();

        $this->getJson("/api/stores/{$store->getKey()}/cart")
            ->assertUnauthorized()
            ->assertJsonPath('code', 40100);
    }

    public function test_customer_can_update_view_and_clear_cart(): void
    {
        $user = User::factory()->create();
        [$store, $table, $dish, $skuA] = $this->makeCatalog(5);
        $skuB = DishSku::factory()->for($store)->for($dish)->create([
            'spec_name' => '加蛋',
            'price' => 900,
            'stock' => 3,
        ]);
        $cartUrl = "/api/stores/{$store->getKey()}/cart";

        $this->apiActingAs($user)
            ->putJson("{$cartUrl}/items/{$skuA->getKey()}", [
                'table_id' => $table->getKey(),
                'quantity' => 2,
            ])
            ->assertOk()
            ->assertJsonPath('data.table_id', $table->getKey())
            ->assertJsonPath('data.total_amount', 3600)
            ->assertJsonPath('data.total_quantity', 2)
            ->assertJsonPath('data.can_checkout', true)
            ->assertJsonPath('data.items.0.sku_id', $skuA->getKey())
            ->assertJsonPath('data.items.0.dish_name', $dish->name)
            ->assertJsonPath('data.items.0.amount', 3600);

        $this->apiActingAs($user)
            ->putJson("{$cartUrl}/items/{$skuB->getKey()}", [
                'table_id' => $table->getKey(),
                'quantity' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('data.total_amount', 4500)
            ->assertJsonPath('data.total_quantity', 3)
            ->assertJsonCount(2, 'data.items');

        $this->apiActingAs($user)
            ->getJson("{$cartUrl}?table_id={$table->getKey()}")
            ->assertOk()
            ->assertJsonPath('data.total_amount', 4500)
            ->assertJsonPath('data.items.0.sku_id', $skuA->getKey())
            ->assertJsonPath('data.items.1.sku_id', $skuB->getKey());

        $this->apiActingAs($user)
            ->deleteJson("{$cartUrl}/items/{$skuA->getKey()}?table_id={$table->getKey()}")
            ->assertOk()
            ->assertJsonPath('data.total_amount', 900)
            ->assertJsonPath('data.total_quantity', 1)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.sku_id', $skuB->getKey());

        $this->apiActingAs($user)
            ->deleteJson("{$cartUrl}?table_id={$table->getKey()}")
            ->assertOk()
            ->assertJsonCount(0, 'data.items')
            ->assertJsonPath('data.total_amount', 0)
            ->assertJsonPath('data.can_checkout', false);
    }

    public function test_cart_is_isolated_by_user_and_table(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        [$store, $table, , $sku] = $this->makeCatalog();
        $cartUrl = "/api/stores/{$store->getKey()}/cart";

        $this->apiActingAs($user)
            ->putJson("{$cartUrl}/items/{$sku->getKey()}", [
                'table_id' => $table->getKey(),
                'quantity' => 1,
            ])
            ->assertOk();

        $this->apiActingAs($otherUser)
            ->getJson("{$cartUrl}?table_id={$table->getKey()}")
            ->assertOk()
            ->assertJsonPath('data.total_quantity', 0);
        $this->apiActingAs($user)
            ->getJson($cartUrl)
            ->assertOk()
            ->assertJsonPath('data.total_quantity', 0);
        $this->apiActingAs($user)
            ->getJson("{$cartUrl}?table_id={$table->getKey()}")
            ->assertOk()
            ->assertJsonPath('data.total_quantity', 1);
    }

    public function test_rejects_quantity_above_stock_with_40930(): void
    {
        $user = User::factory()->create();
        [$store, $table, , $sku] = $this->makeCatalog(2);

        $this->apiActingAs($user)
            ->putJson("/api/stores/{$store->getKey()}/cart/items/{$sku->getKey()}", [
                'table_id' => $table->getKey(),
                'quantity' => 3,
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 40930)
            ->assertJsonPath('message', '库存不足，请调整数量');

        $this->apiActingAs($user)
            ->getJson("/api/stores/{$store->getKey()}/cart?table_id={$table->getKey()}")
            ->assertOk()
            ->assertJsonPath('data.total_quantity', 0);
    }

    public function test_rejects_invalid_quantity_with_42200(): void
    {
        $user = User::factory()->create();
        [$store, $table, , $sku] = $this->makeCatalog();

        $this->apiActingAs($user)
            ->putJson("/api/stores/{$store->getKey()}/cart/items/{$sku->getKey()}", [
                'table_id' => $table->getKey(),
                'quantity' => 0,
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 42200)
            ->assertJsonStructure(['data' => ['errors' => ['quantity']]]);
    }

    public function test_rejects_sku_from_another_store(): void
    {
        $user = User::factory()->create();
        [$store] = $this->makeCatalog();
        [, , , $otherSku] = $this->makeCatalog();

        $this->apiActingAs($user)
            ->putJson("/api/stores/{$store->getKey()}/cart/items/{$otherSku->getKey()}", [
                'quantity' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 42210);
    }

    public function test_rejects_table_from_another_store(): void
    {
        $user = User::factory()->create();
        [$store, , , $sku] = $this->makeCatalog();
        [, $otherTable] = $this->makeCatalog();

        $this->apiActingAs($user)
            ->putJson("/api/stores/{$store->getKey()}/cart/items/{$sku->getKey()}", [
                'table_id' => $otherTable->getKey(),
                'quantity' => 1,
            ])
            ->assertNotFound()
            ->assertJsonPath('code', 40420);
    }

    /**
     * @return array{0: Store, 1: DiningTable, 2: Dish, 3: DishSku}
     */
    private function makeCatalog(int $stock = 5): array
    {
        $store = Store::factory()->create();
        $table = DiningTable::factory()->for($store)->create(['table_no' => 'A01']);
        $category = Category::factory()->for($store)->create();
        $dish = Dish::factory()->for($store)->for($category)->create([
            'name' => '招牌牛肉饭',
            'price' => 1800,
        ]);
        $sku = DishSku::factory()->for($store)->for($dish)->create([
            'spec_name' => '大份',
            'price' => 1800,
            'stock' => $stock,
        ]);

        return [$store, $table, $dish, $sku];
    }
}
