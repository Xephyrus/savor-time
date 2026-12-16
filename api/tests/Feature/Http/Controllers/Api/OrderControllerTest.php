<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Enums\TableStatus;
use App\Models\Category;
use App\Models\DiningTable;
use App\Models\Dish;
use App\Models\DishSku;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class OrderControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_customer_can_create_dine_in_order_idempotently(): void
    {
        $this->travelTo('2026-12-16 09:00:00');
        $user = User::factory()->create();
        [$store, $table, $dish, $sku] = $this->makeCatalog();
        $payload = $this->orderPayload($store, $table, $sku);

        $response = $this->apiActingAs($user)->postJson('/api/orders', $payload);

        $response->assertCreated()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.store_id', $store->getKey())
            ->assertJsonPath('data.table_id', $table->getKey())
            ->assertJsonPath('data.table_no', 'A01')
            ->assertJsonPath('data.status', OrderStatus::WaitPay->value)
            ->assertJsonPath('data.total_amount', 3600)
            ->assertJsonPath('data.discount_amount', 0)
            ->assertJsonPath('data.pay_amount', 3600)
            ->assertJsonPath('data.tableware_count', 2)
            ->assertJsonPath('data.dining_count', 2)
            ->assertJsonPath('data.expire_at', '2026-12-16T09:15:00+08:00')
            ->assertJsonPath('data.items.0.dish_name', $dish->name)
            ->assertJsonPath('data.items.0.quantity', 2)
            ->assertJsonPath('data.items.0.amount', 3600)
            ->assertJsonPath('data.items.0.attrs.0', '少辣');

        $orderNo = $response->json('data.order_no');
        $this->assertIsString($orderNo);
        $this->assertMatchesRegularExpression('/^SO\d{14}[A-Z0-9]{6}$/', $orderNo);
        $pickupCode = $response->json('data.pickup_code');
        $this->assertIsString($pickupCode);
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{6}$/', $pickupCode);
        $order = Order::query()->where('order_no', $orderNo)->firstOrFail();
        $this->assertSame($pickupCode, $order->pickup_code);
        $this->assertDatabaseHas('orders', [
            'order_no' => $orderNo,
            'status' => OrderStatus::WaitPay->value,
            'pay_amount' => 3600,
            'version' => 0,
        ]);
        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->getKey(),
            'dish_name' => $dish->name,
            'unit_price' => 1800,
            'quantity' => 2,
            'amount' => 3600,
        ]);
        $this->assertSame(['少辣'], $order->items()->firstOrFail()->attrs);

        $table->refresh();
        $sku->refresh();
        $this->assertSame(TableStatus::Occupied, $table->status);
        $this->assertSame($order->getKey(), $table->current_order_id);
        $this->assertSame(8, $sku->stock);
        $this->assertSame(1, $sku->version);
        $this->assertDatabaseHas('idempotency_records', [
            'scope' => 'order_create',
            'idem_key' => $user->getKey().':'.$table->getKey().':'.$payload['client_token'],
        ]);

        $payload['items'][0]['quantity'] = 5;
        $this->apiActingAs($user)->postJson('/api/orders', $payload)
            ->assertCreated()
            ->assertJsonPath('data.order_no', $orderNo)
            ->assertJsonPath('data.pickup_code', $pickupCode)
            ->assertJsonPath('data.total_amount', 3600);
        $this->assertDatabaseCount('orders', 1);
        $this->assertSame(8, $sku->fresh()->stock);

        $this->apiActingAs($user)->getJson("/api/orders/{$orderNo}")
            ->assertOk()
            ->assertJsonPath('data.order_no', $orderNo)
            ->assertJsonPath('data.items.0.quantity', 2);
        $this->apiActingAs($user)->getJson('/api/orders?scope=active')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.order_no', $orderNo);
    }

    public function test_order_creation_rolls_back_when_stock_is_insufficient(): void
    {
        $user = User::factory()->create();
        [$store, $table, , $sku] = $this->makeCatalog(1);
        $payload = $this->orderPayload($store, $table, $sku);

        $this->apiActingAs($user)->postJson('/api/orders', $payload)
            ->assertStatus(409)
            ->assertJsonPath('code', 40930);

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        $this->assertDatabaseCount('idempotency_records', 0);
        $this->assertSame(1, $sku->fresh()->stock);
        $table->refresh();
        $this->assertSame(TableStatus::Free, $table->status);
        $this->assertNull($table->current_order_id);
    }

    public function test_occupied_table_rejects_order_without_deducting_stock(): void
    {
        $user = User::factory()->create();
        [$store, $table, , $sku] = $this->makeCatalog();
        $existingOrder = Order::factory()->for($store)->for($user)->create([
            'status' => OrderStatus::Paid,
            'table_id' => $table->getKey(),
            'table_no' => $table->table_no,
        ]);
        $table->update(['status' => TableStatus::Occupied, 'current_order_id' => $existingOrder->getKey()]);

        $this->apiActingAs($user)->postJson('/api/orders', $this->orderPayload($store, $table, $sku))
            ->assertStatus(409)
            ->assertJsonPath('code', 40920);

        $this->assertDatabaseCount('orders', 1);
        $this->assertSame($existingOrder->getKey(), Order::query()->firstOrFail()->getKey());
        $this->assertSame(10, $sku->fresh()->stock);
    }

    public function test_opened_table_without_order_can_accept_customer_order(): void
    {
        $user = User::factory()->create();
        [$store, $table, , $sku] = $this->makeCatalog();
        $table->update(['status' => TableStatus::Occupied, 'current_order_id' => null]);

        $response = $this->apiActingAs($user)->postJson('/api/orders', $this->orderPayload($store, $table, $sku))
            ->assertCreated();

        $order = Order::query()->where('order_no', $response->json('data.order_no'))->firstOrFail();
        $table->refresh();
        $this->assertSame(TableStatus::Occupied, $table->status);
        $this->assertSame($order->getKey(), $table->current_order_id);
        $this->assertSame($table->getKey(), $order->table_id);
        $this->assertSame(8, $sku->fresh()->stock);
    }

    public function test_pickup_order_can_be_created_from_cart_without_occupying_table(): void
    {
        $user = User::factory()->create();
        [$store, $table, , $sku] = $this->makeCatalog();

        $this->apiActingAs($user)->putJson(
            "/api/stores/{$store->getKey()}/cart/items/{$sku->getKey()}",
            ['quantity' => 2],
        )->assertOk();

        $this->apiActingAs($user)->postJson('/api/orders', [
            'store_id' => $store->getKey(),
            'order_type' => 2,
            'client_token' => 'pickup-token-0001',
            'remark' => '打包',
        ])
            ->assertCreated()
            ->assertJsonPath('data.order_type', 2)
            ->assertJsonPath('data.table_id', null)
            ->assertJsonPath('data.total_amount', 3600)
            ->assertJsonPath('data.remark', '打包');

        $this->assertDatabaseCount('orders', 1);
        $this->assertSame(8, $sku->fresh()->stock);
        $table->refresh();
        $this->assertSame(TableStatus::Free, $table->status);
        $this->assertNull($table->current_order_id);
        $this->apiActingAs($user)->getJson("/api/stores/{$store->getKey()}/cart")
            ->assertOk()
            ->assertJsonPath('data.total_quantity', 0);
    }

    public function test_customer_can_cancel_waiting_payment_order_and_resources_are_released(): void
    {
        $user = User::factory()->create();
        [$store, $table, , $sku] = $this->makeCatalog();

        $response = $this->apiActingAs($user)->postJson(
            '/api/orders',
            $this->orderPayload($store, $table, $sku),
        )->assertCreated();
        $orderNo = $response->json('data.order_no');

        $this->apiActingAs($user)->postJson("/api/orders/{$orderNo}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Closed->value)
            ->assertJsonPath('data.status_label', '已关闭');

        $this->assertDatabaseHas('orders', [
            'order_no' => $orderNo,
            'status' => OrderStatus::Closed->value,
            'version' => 1,
        ]);
        $table->refresh();
        $this->assertSame(TableStatus::Free, $table->status);
        $this->assertNull($table->current_order_id);
        $this->assertSame(10, $sku->fresh()->stock);

        $this->apiActingAs($user)->postJson("/api/orders/{$orderNo}/cancel")
            ->assertStatus(409)
            ->assertJsonPath('code', 40940);
    }

    public function test_customer_cannot_read_another_users_order(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $store = Store::factory()->create();
        $order = Order::factory()->for($owner)->for($store)->create();

        $this->apiActingAs($otherUser)->getJson("/api/orders/{$order->order_no}")
            ->assertNotFound()
            ->assertJsonPath('code', 40400);
        $this->apiActingAs($otherUser)->getJson('/api/orders')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 0);
    }

    public function test_order_validation_requires_client_token_and_table_for_dine_in(): void
    {
        $user = User::factory()->create();
        $store = Store::factory()->create();

        $this->apiActingAs($user)->postJson('/api/orders', [
            'store_id' => $store->getKey(),
            'order_type' => 1,
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 42200)
            ->assertJsonStructure(['data' => ['errors' => ['client_token', 'table_id']]]);
    }

    /**
     * @return array{0: Store, 1: DiningTable, 2: Dish, 3: DishSku}
     */
    private function makeCatalog(int $stock = 10): array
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

    /**
     * @return array<string, mixed>
     */
    private function orderPayload(Store $store, DiningTable $table, DishSku $sku): array
    {
        return [
            'store_id' => $store->getKey(),
            'order_type' => 1,
            'table_id' => $table->getKey(),
            'client_token' => 'client-token-0001',
            'items' => [
                ['sku_id' => $sku->getKey(), 'quantity' => 2, 'attrs' => ['少辣']],
            ],
            'remark' => '不要香菜',
            'tableware_count' => 2,
            'dining_count' => 2,
        ];
    }
}
