<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\ErrorCode;
use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\DiningTable;
use App\Models\Dish;
use App\Models\DishSku;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Store;
use App\Models\User;
use App\Services\Cart\CartService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class OrderReorderTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_own_order_can_be_reordered_and_merges_with_existing_cart_quantity(): void
    {
        $user = User::factory()->create();
        [$store, $dish, $sku] = $this->makeCatalog();
        $order = $this->makeOrder($user, $store, [$dish, $sku, 2]);
        $this->app->make(CartService::class)->putItem($user, $store, null, $sku, 1);

        $this->postJson("/api/orders/{$order->order_no}/reorder")->assertUnauthorized();
        $this->apiActingAs($user)->postJson("/api/orders/{$order->order_no}/reorder", [])
            ->assertOk()
            ->assertJsonPath('data.total_quantity', 3)
            ->assertJsonPath('data.total_amount', 5400)
            ->assertJsonPath('data.items.0.sku_id', $sku->getKey())
            ->assertJsonPath('data.items.0.quantity', 3)
            ->assertJsonPath('data.can_checkout', true);
    }

    public function test_reorder_is_rejected_without_partial_cart_changes_when_one_sku_is_unavailable(): void
    {
        $user = User::factory()->create();
        $store = Store::factory()->create();
        $category = Category::factory()->for($store)->create();
        $dishA = Dish::factory()->for($store)->for($category)->create(['price' => 1800, 'status' => 1]);
        $dishB = Dish::factory()->for($store)->for($category)->create(['price' => 1200, 'status' => 1]);
        $skuA = DishSku::factory()->for($store)->for($dishA)->create(['price' => 1800, 'stock' => 10, 'status' => 1, 'sold_out' => 0]);
        $skuB = DishSku::factory()->for($store)->for($dishB)->create(['price' => 1200, 'stock' => 10, 'status' => 0, 'sold_out' => 0]);
        $order = Order::factory()->for($store)->for($user)->create(['status' => OrderStatus::Completed]);
        OrderItem::factory()->for($order)->create([
            'store_id' => $store->getKey(),
            'dish_id' => $dishA->getKey(),
            'sku_id' => $skuA->getKey(),
            'quantity' => 1,
            'unit_price' => 1800,
            'amount' => 1800,
        ]);
        OrderItem::factory()->for($order)->create([
            'store_id' => $store->getKey(),
            'dish_id' => $dishB->getKey(),
            'sku_id' => $skuB->getKey(),
            'quantity' => 1,
            'unit_price' => 1200,
            'amount' => 1200,
        ]);

        $this->apiActingAs($user)->postJson("/api/orders/{$order->order_no}/reorder", [])
            ->assertStatus(422)
            ->assertJsonPath('code', ErrorCode::SkuUnavailable->value);
        $cart = $this->app->make(CartService::class)->summary($user, $store, null);
        $this->assertSame([], $cart['items']);
        $this->assertSame(0, $cart['total_quantity']);
    }

    public function test_reorder_rejects_other_users_order_foreign_table_and_insufficient_stock(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        [$store, $dish, $sku] = $this->makeCatalog();
        $order = $this->makeOrder($user, $store, [$dish, $sku, 2]);
        $otherStore = Store::factory()->create();
        $otherTable = DiningTable::factory()->for($otherStore)->create();

        $this->apiActingAs($other)->postJson("/api/orders/{$order->order_no}/reorder", [])
            ->assertNotFound()
            ->assertJsonPath('code', ErrorCode::NotFound->value);
        $this->apiActingAs($user)->postJson("/api/orders/{$order->order_no}/reorder", [
            'table_id' => $otherTable->getKey(),
        ])->assertNotFound()->assertJsonPath('code', ErrorCode::TableNotFound->value);

        $sku->update(['stock' => 1]);
        $this->apiActingAs($user)->postJson("/api/orders/{$order->order_no}/reorder", [])
            ->assertStatus(409)
            ->assertJsonPath('code', ErrorCode::OutOfStock->value);
        $this->assertSame([], $this->app->make(CartService::class)->summary($user, $store, null)['items']);
    }

    /**
     * @return array{0: Store, 1: Dish, 2: DishSku}
     */
    private function makeCatalog(): array
    {
        $store = Store::factory()->create();
        $category = Category::factory()->for($store)->create();
        $dish = Dish::factory()->for($store)->for($category)->create(['price' => 1800, 'status' => 1]);
        $sku = DishSku::factory()->for($store)->for($dish)->create([
            'price' => 1800,
            'stock' => 10,
            'status' => 1,
            'sold_out' => 0,
        ]);

        return [$store, $dish, $sku];
    }

    /**
     * @param  array{0: Dish, 1: DishSku, 2: int}  $item
     */
    private function makeOrder(User $user, Store $store, array $item): Order
    {
        $order = Order::factory()->for($store)->for($user)->create([
            'status' => OrderStatus::Completed,
            'total_amount' => 3600,
            'pay_amount' => 3600,
            'paid_amount' => 3600,
        ]);
        OrderItem::factory()->for($order)->create([
            'store_id' => $store->getKey(),
            'dish_id' => $item[0]->getKey(),
            'sku_id' => $item[1]->getKey(),
            'quantity' => $item[2],
            'unit_price' => 1800,
            'amount' => 1800 * $item[2],
        ]);

        return $order;
    }
}
