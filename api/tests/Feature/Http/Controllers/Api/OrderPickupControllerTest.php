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

class OrderPickupControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_staff_can_verify_ready_order_with_pickup_code_and_complete_it(): void
    {
        [$store, $cashier] = $this->makeStaff(StoreRole::Cashier);
        $table = DiningTable::factory()->for($store)->create(['status' => TableStatus::Occupied]);
        $order = $this->makeReadyOrder($store, $table, 'AB12CD');

        $this->apiActingAs($cashier)->postJson("/api/store/orders/{$order->order_no}/verify", [
            'pickup_code' => ' ab12cd ',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', OrderStatus::Completed->value)
            ->assertJsonPath('data.pickup_code', 'AB12CD')
            ->assertJsonPath('data.version', 1);

        $order->refresh();
        $this->assertSame(OrderStatus::Completed, $order->status);
        $this->assertNotNull($order->completed_at);
        $table->refresh();
        $this->assertSame(TableStatus::NeedsCleaning, $table->status);
        $this->assertNull($table->current_order_id);

        $this->apiActingAs($cashier)->postJson("/api/store/orders/{$order->order_no}/verify", [
            'pickup_code' => 'AB12CD',
        ])->assertStatus(409)->assertJsonPath('code', 40952);
    }

    public function test_wrong_pickup_code_is_rejected_without_changing_order_or_table(): void
    {
        [$store, $cashier] = $this->makeStaff(StoreRole::Cashier);
        $table = DiningTable::factory()->for($store)->create(['status' => TableStatus::Occupied]);
        $order = $this->makeReadyOrder($store, $table, 'ZX98QP');

        $this->apiActingAs($cashier)->postJson("/api/store/orders/{$order->order_no}/verify", [
            'pickup_code' => 'AB12CD',
        ])->assertStatus(409)->assertJsonPath('code', 40953);

        $this->assertSame(OrderStatus::Ready, $order->fresh()->status);
        $this->assertSame(0, $order->fresh()->version);
        $this->assertNull($order->fresh()->completed_at);
        $this->assertSame($order->getKey(), $table->fresh()->current_order_id);
        $this->assertSame(TableStatus::Occupied, $table->fresh()->status);
    }

    public function test_only_ready_order_can_be_verified_and_validation_is_enforced(): void
    {
        [$store, $cashier] = $this->makeStaff(StoreRole::Cashier);
        $order = Order::factory()->for($store)->for(User::factory())->create([
            'status' => OrderStatus::Preparing,
            'pickup_code' => 'AB12CD',
        ]);

        $this->apiActingAs($cashier)->postJson("/api/store/orders/{$order->order_no}/verify", [
            'pickup_code' => 'AB12CD',
        ])->assertStatus(409)->assertJsonPath('code', 40952);
        $this->assertSame(OrderStatus::Preparing, $order->fresh()->status);
        $this->apiActingAs($cashier)->postJson("/api/store/orders/{$order->order_no}/verify", [
            'pickup_code' => 'ABC',
        ])->assertStatus(422)->assertJsonStructure(['data' => ['errors' => ['pickup_code']]]);
        $this->apiActingAs($cashier)->postJson("/api/store/orders/{$order->order_no}/verify", [])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['errors' => ['pickup_code']]]);
    }

    public function test_pickup_verification_requires_complete_permission_and_store_membership(): void
    {
        [$store, $cashier] = $this->makeStaff(StoreRole::Cashier);
        $order = $this->makeReadyOrder($store, null, 'AB12CD');
        [, $kitchen] = $this->makeStaff(StoreRole::Kitchen, $store);
        $otherStore = Store::factory()->create();
        $otherStaff = User::factory()->create();
        StoreUser::factory()->for($otherStore)->for($otherStaff)->create(['role' => StoreRole::Manager]);

        $this->apiActingAs($kitchen)->postJson("/api/store/orders/{$order->order_no}/verify", [
            'pickup_code' => 'AB12CD',
        ])->assertForbidden()->assertJsonPath('code', 40300);
        $this->apiActingAs($otherStaff)->postJson("/api/store/orders/{$order->order_no}/verify", [
            'pickup_code' => 'AB12CD',
        ])->assertNotFound()->assertJsonPath('code', 40400);
        $this->assertSame(OrderStatus::Ready, $order->fresh()->status);
        $this->apiActingAs($cashier)->postJson("/api/store/orders/{$order->order_no}/verify", [
            'pickup_code' => 'AB12CD',
        ])->assertOk();
    }

    private function makeReadyOrder(Store $store, ?DiningTable $table, string $pickupCode): Order
    {
        $order = Order::factory()->for($store)->for(User::factory())->create([
            'status' => OrderStatus::Ready,
            'pickup_code' => $pickupCode,
            'table_id' => $table?->getKey(),
            'table_no' => $table?->table_no,
            'total_amount' => 1800,
            'pay_amount' => 1800,
            'paid_amount' => 1800,
            'paid_at' => now(),
        ]);
        $table?->forceFill([
            'status' => TableStatus::Occupied,
            'current_order_id' => $order->getKey(),
        ])->save();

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
