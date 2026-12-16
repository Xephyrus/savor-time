<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Enums\StoreRole;
use App\Enums\TableStatus;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\Store;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class MerchantOrderControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_staff_can_accept_mark_ready_and_complete_order(): void
    {
        [$store, $staff] = $this->makeStaff(StoreRole::Manager);
        $customer = User::factory()->create();
        $table = DiningTable::factory()->for($store)->create(['table_no' => 'A01']);
        $order = Order::factory()->for($store)->for($customer)->create([
            'status' => OrderStatus::Paid,
            'table_id' => $table->getKey(),
            'table_no' => 'A01',
            'pay_amount' => 1800,
            'total_amount' => 1800,
        ]);
        $table->update(['status' => TableStatus::Occupied, 'current_order_id' => $order->getKey()]);
        $base = "/api/store/orders/{$order->order_no}";

        $this->apiActingAs($staff)->getJson($base)
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Paid->value)
            ->assertJsonPath('data.store_name', $store->name);
        $this->apiActingAs($staff)->postJson("{$base}/accept")
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Preparing->value)
            ->assertJsonPath('data.version', 1);
        $this->apiActingAs($staff)->postJson("{$base}/ready")
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Ready->value)
            ->assertJsonPath('data.version', 2);
        $this->apiActingAs($staff)->postJson("{$base}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Completed->value)
            ->assertJsonPath('data.version', 3);

        $order->refresh();
        $this->assertNotNull($order->completed_at);
        $table->refresh();
        $this->assertSame(TableStatus::NeedsCleaning, $table->status);
        $this->assertNull($table->current_order_id);
        $this->assertSame(1, $table->version);

        $this->apiActingAs($staff)->postJson("{$base}/complete")
            ->assertStatus(409)
            ->assertJsonPath('code', 40950);
    }

    public function test_kitchen_role_can_mark_ready_but_cannot_accept_order(): void
    {
        [$store, $kitchen] = $this->makeStaff(StoreRole::Kitchen);
        $customer = User::factory()->create();
        $paid = Order::factory()->for($store)->for($customer)->create(['status' => OrderStatus::Paid]);
        $preparing = Order::factory()->for($store)->for($customer)->create(['status' => OrderStatus::Preparing]);

        $this->apiActingAs($kitchen)->postJson("/api/store/orders/{$paid->order_no}/accept")
            ->assertForbidden()
            ->assertJsonPath('code', 40300);
        $this->assertSame(OrderStatus::Paid, $paid->fresh()->status);
        $this->apiActingAs($kitchen)->getJson('/api/store/orders')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 2);
        $this->apiActingAs($kitchen)->postJson("/api/store/orders/{$preparing->order_no}/ready")
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Ready->value);
    }

    public function test_staff_cannot_access_or_modify_another_stores_orders(): void
    {
        [, $staff] = $this->makeStaff(StoreRole::Manager);
        $otherStore = Store::factory()->create();
        $otherOrder = Order::factory()->for($otherStore)->for(User::factory())->create(['status' => OrderStatus::Paid]);

        $this->apiActingAs($staff)->getJson("/api/store/orders/{$otherOrder->order_no}")
            ->assertNotFound()
            ->assertJsonPath('code', 40400);
        $this->apiActingAs($staff)->postJson("/api/store/orders/{$otherOrder->order_no}/accept")
            ->assertNotFound()
            ->assertJsonPath('code', 40400);
        $this->apiActingAs($staff)->getJson('/api/store/orders')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 0);
        $this->apiActingAs($staff)->getJson('/api/store/orders?store_id='.$otherStore->getKey())
            ->assertNotFound()
            ->assertJsonPath('code', 40400);
        $this->assertSame(OrderStatus::Paid, $otherOrder->fresh()->status);
    }

    public function test_order_queue_can_be_filtered_by_status_and_customer_is_forbidden(): void
    {
        [$store, $staff] = $this->makeStaff(StoreRole::Cashier);
        $customer = User::factory()->create();
        $paid = Order::factory()->for($store)->for($customer)->create(['status' => OrderStatus::Paid]);
        Order::factory()->for($store)->for($customer)->create(['status' => OrderStatus::Completed]);

        $this->apiActingAs($staff)->getJson('/api/store/orders?status=PAID')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.order_no', $paid->order_no);
        $this->apiActingAs($staff)->getJson('/api/store/orders?per_page=1&page=2')
            ->assertOk()
            ->assertJsonPath('data.pagination.per_page', 1)
            ->assertJsonPath('data.pagination.current_page', 2)
            ->assertJsonCount(1, 'data.items');

        $this->apiActingAs($customer)->getJson('/api/store/orders')
            ->assertForbidden()
            ->assertJsonPath('code', 40300);
    }

    /**
     * @return array{0: Store, 1: User}
     */
    private function makeStaff(StoreRole $role): array
    {
        $store = Store::factory()->create();
        $staff = User::factory()->create();
        StoreUser::factory()->for($store)->for($staff)->create(['role' => $role]);

        return [$store, $staff];
    }
}
