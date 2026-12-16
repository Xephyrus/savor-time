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

class StoreTableControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_staff_can_list_tables_with_statuses(): void
    {
        [$store, $staff] = $this->makeStaff(StoreRole::Manager);
        DiningTable::factory()->for($store)->create(['table_no' => 'A01', 'status' => TableStatus::Free]);
        DiningTable::factory()->for($store)->create(['table_no' => 'A02', 'status' => TableStatus::Occupied]);
        DiningTable::factory()->for($store)->create(['table_no' => 'A03', 'status' => TableStatus::NeedsCleaning]);

        $response = $this->apiActingAs($staff)->getJson('/api/store/tables?store_id='.$store->getKey());

        $response->assertOk()
            ->assertJsonCount(3, 'data.items')
            ->assertJsonFragment(['table_no' => 'A02', 'status' => TableStatus::Occupied->value, 'status_label' => '占用'])
            ->assertJsonFragment(['table_no' => 'A03', 'status' => TableStatus::NeedsCleaning->value, 'status_label' => '待清台']);
    }

    public function test_cleaning_moves_needs_cleaning_table_to_free_and_rejects_occupied_table(): void
    {
        [$store, $staff] = $this->makeStaff(StoreRole::Cashier);
        $needsCleaning = DiningTable::factory()->for($store)->create([
            'table_no' => 'A01',
            'status' => TableStatus::NeedsCleaning,
            'version' => 2,
        ]);
        $free = DiningTable::factory()->for($store)->create(['table_no' => 'A02', 'status' => TableStatus::Free]);
        $occupied = DiningTable::factory()->for($store)->create(['table_no' => 'A03', 'status' => TableStatus::Occupied]);

        $this->apiActingAs($staff)->postJson("/api/store/tables/{$needsCleaning->getKey()}/clean")
            ->assertOk()
            ->assertJsonPath('data.status', TableStatus::Free->value)
            ->assertJsonPath('data.status_label', '空闲')
            ->assertJsonPath('data.current_order_id', null)
            ->assertJsonPath('data.version', 3);
        $this->assertDatabaseHas('tables', ['id' => $needsCleaning->getKey(), 'status' => TableStatus::Free->value, 'version' => 3]);

        $this->apiActingAs($staff)->postJson("/api/store/tables/{$free->getKey()}/clean")
            ->assertOk()
            ->assertJsonPath('data.status', TableStatus::Free->value)
            ->assertJsonPath('data.version', 0);
        $this->apiActingAs($staff)->postJson("/api/store/tables/{$occupied->getKey()}/clean")
            ->assertStatus(409)
            ->assertJsonPath('code', 40922);
        $this->assertDatabaseHas('tables', ['id' => $occupied->getKey(), 'status' => TableStatus::Occupied->value]);
    }

    public function test_table_access_is_scoped_to_store_and_requires_permission(): void
    {
        [$store, $manager] = $this->makeStaff(StoreRole::Manager);
        $otherStore = Store::factory()->create();
        $otherTable = DiningTable::factory()->for($otherStore)->create(['status' => TableStatus::NeedsCleaning]);
        $other = User::factory()->create();
        StoreUser::factory()->for($otherStore)->for($other)->create(['role' => StoreRole::Kitchen]);

        $this->apiActingAs($manager)->postJson("/api/store/tables/{$otherTable->getKey()}/clean")
            ->assertNotFound()
            ->assertJsonPath('code', 40400);
        $this->apiActingAs($manager)->getJson('/api/store/tables?store_id='.$otherStore->getKey())
            ->assertNotFound()
            ->assertJsonPath('code', 40400);

        [, $kitchen] = $this->makeStaff(StoreRole::Kitchen, $store);
        $this->apiActingAs($kitchen)->getJson('/api/store/tables')
            ->assertForbidden()
            ->assertJsonPath('code', 40300);
    }

    public function test_staff_can_open_table_and_opened_table_accepts_no_second_open(): void
    {
        [$store, $cashier] = $this->makeStaff(StoreRole::Cashier);
        $free = DiningTable::factory()->for($store)->create(['table_no' => 'B01', 'status' => TableStatus::Free]);
        $opened = DiningTable::factory()->for($store)->create(['table_no' => 'B02', 'status' => TableStatus::Occupied]);
        $cleaning = DiningTable::factory()->for($store)->create(['table_no' => 'B03', 'status' => TableStatus::NeedsCleaning]);
        $withOrder = DiningTable::factory()->for($store)->create(['table_no' => 'B04', 'status' => TableStatus::Occupied]);
        $order = Order::factory()->for($store)->for(User::factory())->create(['status' => OrderStatus::Paid]);
        $withOrder->update(['current_order_id' => $order->getKey()]);

        $this->apiActingAs($cashier)->postJson("/api/store/tables/{$free->getKey()}/open")
            ->assertOk()
            ->assertJsonPath('data.status', TableStatus::Occupied->value)
            ->assertJsonPath('data.current_order_id', null)
            ->assertJsonPath('data.version', 1);
        $this->apiActingAs($cashier)->postJson("/api/store/tables/{$free->getKey()}/open")
            ->assertOk()
            ->assertJsonPath('data.version', 1);
        $this->apiActingAs($cashier)->postJson("/api/store/tables/{$opened->getKey()}/open")
            ->assertOk()
            ->assertJsonPath('data.status', TableStatus::Occupied->value);
        $this->apiActingAs($cashier)->postJson("/api/store/tables/{$cleaning->getKey()}/open")
            ->assertStatus(409)
            ->assertJsonPath('code', 40921);
        $this->apiActingAs($cashier)->postJson("/api/store/tables/{$withOrder->getKey()}/open")
            ->assertStatus(409)
            ->assertJsonPath('code', 40920);
        $this->assertDatabaseHas('tables', ['id' => $cleaning->getKey(), 'status' => TableStatus::NeedsCleaning->value]);
    }

    public function test_staff_can_transfer_active_order_to_a_free_table(): void
    {
        [$store, $manager] = $this->makeStaff(StoreRole::Manager);
        $source = DiningTable::factory()->for($store)->create(['table_no' => 'A01', 'status' => TableStatus::Occupied, 'version' => 2]);
        $target = DiningTable::factory()->for($store)->create(['table_no' => 'A02', 'status' => TableStatus::Free]);
        $order = $this->occupy($store, $source, OrderStatus::Preparing);

        $this->apiActingAs($manager)->postJson("/api/store/tables/{$source->getKey()}/transfer", [
            'target_table_id' => $target->getKey(),
        ])
            ->assertOk()
            ->assertJsonPath('data.order.order_no', $order->order_no)
            ->assertJsonPath('data.order.status', OrderStatus::Preparing->value)
            ->assertJsonPath('data.order.table_id', $target->getKey())
            ->assertJsonPath('data.order.table_no', 'A02')
            ->assertJsonPath('data.source_table.status', TableStatus::NeedsCleaning->value)
            ->assertJsonPath('data.source_table.current_order_id', null)
            ->assertJsonPath('data.source_table.version', 3)
            ->assertJsonPath('data.target_table.status', TableStatus::Occupied->value)
            ->assertJsonPath('data.target_table.current_order_id', $order->getKey())
            ->assertJsonPath('data.target_table.version', 1);
        $this->assertDatabaseHas('orders', [
            'id' => $order->getKey(),
            'status' => OrderStatus::Preparing->value,
            'table_id' => $target->getKey(),
            'table_no' => 'A02',
        ]);
        $this->apiActingAs($manager)->postJson("/api/store/tables/{$source->getKey()}/transfer", [
            'target_table_id' => $target->getKey(),
        ])->assertStatus(409)->assertJsonPath('code', 40923);
    }

    public function test_transfer_rejects_busy_cleaning_or_foreign_target_table(): void
    {
        [$store, $manager] = $this->makeStaff(StoreRole::Manager);
        $source = DiningTable::factory()->for($store)->create(['table_no' => 'A01', 'status' => TableStatus::Occupied]);
        $this->occupy($store, $source, OrderStatus::Paid);
        $busy = DiningTable::factory()->for($store)->create(['table_no' => 'A02', 'status' => TableStatus::Occupied]);
        $cleaning = DiningTable::factory()->for($store)->create(['table_no' => 'A03', 'status' => TableStatus::NeedsCleaning]);
        $otherStore = Store::factory()->create();
        $foreign = DiningTable::factory()->for($otherStore)->create(['status' => TableStatus::Free]);

        $this->apiActingAs($manager)->postJson("/api/store/tables/{$source->getKey()}/transfer", [
            'target_table_id' => $busy->getKey(),
        ])->assertStatus(409)->assertJsonPath('code', 40920);
        $this->apiActingAs($manager)->postJson("/api/store/tables/{$source->getKey()}/transfer", [
            'target_table_id' => $cleaning->getKey(),
        ])->assertStatus(409)->assertJsonPath('code', 40921);
        $this->apiActingAs($manager)->postJson("/api/store/tables/{$source->getKey()}/transfer", [
            'target_table_id' => $foreign->getKey(),
        ])->assertNotFound()->assertJsonPath('code', 40420);
        $this->assertDatabaseHas('tables', ['id' => $source->getKey(), 'status' => TableStatus::Occupied->value]);
    }

    public function test_staff_can_merge_active_order_into_opened_empty_table(): void
    {
        [$store, $cashier] = $this->makeStaff(StoreRole::Cashier);
        $source = DiningTable::factory()->for($store)->create(['table_no' => 'A01', 'status' => TableStatus::Occupied]);
        $openedTarget = DiningTable::factory()->for($store)->create(['table_no' => 'A02', 'status' => TableStatus::Occupied]);
        $order = $this->occupy($store, $source, OrderStatus::Paid);

        $this->apiActingAs($cashier)->postJson("/api/store/tables/{$source->getKey()}/merge", [
            'target_table_id' => $openedTarget->getKey(),
        ])
            ->assertOk()
            ->assertJsonPath('data.order.table_id', $openedTarget->getKey())
            ->assertJsonPath('data.order.table_no', 'A02')
            ->assertJsonPath('data.source_table.status', TableStatus::NeedsCleaning->value)
            ->assertJsonPath('data.target_table.status', TableStatus::Occupied->value)
            ->assertJsonPath('data.target_table.current_order_id', $order->getKey());
        $this->assertDatabaseHas('orders', [
            'id' => $order->getKey(),
            'table_id' => $openedTarget->getKey(),
            'table_no' => 'A02',
        ]);

        $secondSource = DiningTable::factory()->for($store)->create(['table_no' => 'A03', 'status' => TableStatus::Occupied]);
        $this->occupy($store, $secondSource, OrderStatus::Paid);
        $freeTarget = DiningTable::factory()->for($store)->create(['table_no' => 'A04', 'status' => TableStatus::Free]);
        $this->apiActingAs($cashier)->postJson("/api/store/tables/{$secondSource->getKey()}/merge", [
            'target_table_id' => $freeTarget->getKey(),
        ])->assertStatus(409)->assertJsonPath('code', 40924);
        $this->apiActingAs($cashier)->postJson("/api/store/tables/{$secondSource->getKey()}/merge", [
            'target_table_id' => $openedTarget->getKey(),
        ])->assertStatus(409)->assertJsonPath('code', 40924);
        $this->assertDatabaseHas('tables', ['id' => $secondSource->getKey(), 'status' => TableStatus::Occupied->value]);
    }

    private function occupy(Store $store, DiningTable $table, OrderStatus $status): Order
    {
        $order = Order::factory()->for($store)->for(User::factory())->create([
            'status' => $status,
            'table_id' => $table->getKey(),
            'table_no' => $table->table_no,
            'total_amount' => 1800,
            'pay_amount' => 1800,
            'paid_amount' => $status === OrderStatus::WaitPay ? 0 : 1800,
            'paid_at' => $status === OrderStatus::WaitPay ? null : now(),
        ]);
        $table->forceFill(['status' => TableStatus::Occupied, 'current_order_id' => $order->getKey()])->save();

        return $order;
    }

    /**
     * @return array{0: Store, 1: User}
     */
    private function makeStaff(StoreRole $role, ?Store $store = null): array
    {
        $store ??= Store::factory()->create();
        $user = User::factory()->create();
        StoreUser::factory()->for($store)->for($user)->create(['role' => $role]);

        return [$store, $user];
    }
}
