<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Enums\StoreRole;
use App\Enums\TableStatus;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Store;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class StoreDashboardControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_dashboard_aggregates_today_orders_revenue_tables_and_top_dishes(): void
    {
        $this->travelTo('2026-12-16 12:00:00');
        [$store, $manager] = $this->makeStaff(StoreRole::Manager);
        foreach ([
            ['A01', TableStatus::Free],
            ['A02', TableStatus::Free],
            ['A03', TableStatus::Occupied],
            ['A04', TableStatus::NeedsCleaning],
        ] as [$tableNo, $status]) {
            DiningTable::factory()->for($store)->create(['table_no' => $tableNo, 'status' => $status]);
        }

        $customer = User::factory()->create();
        $paid = $this->makeOrder($store, $customer, OrderStatus::Paid, 3600);
        $preparing = $this->makeOrder($store, $customer, OrderStatus::Preparing, 1800);
        $completed = $this->makeOrder($store, $customer, OrderStatus::Completed, 900);
        $this->makeOrder($store, $customer, OrderStatus::WaitPay, 1000, false);
        $this->makeOrder($store, $customer, OrderStatus::Closed, 500, false);
        $this->addItem($paid, '招牌牛肉饭', 2, 3600);
        $this->addItem($preparing, '招牌牛肉饭', 1, 1800);
        $this->addItem($completed, '酸梅汤', 1, 900);

        $this->apiActingAs($manager)->getJson('/api/store/dashboard?store_id='.$store->getKey())
            ->assertOk()
            ->assertJsonPath('data.date', '2026-12-16')
            ->assertJsonPath('data.order_count', 5)
            ->assertJsonPath('data.paid_order_count', 3)
            ->assertJsonPath('data.revenue_amount', 6300)
            ->assertJsonPath('data.average_ticket_amount', 2100)
            ->assertJsonPath('data.status_counts.WAIT_PAY', 1)
            ->assertJsonPath('data.status_counts.PAID', 1)
            ->assertJsonPath('data.status_counts.PREPARING', 1)
            ->assertJsonPath('data.status_counts.COMPLETED', 1)
            ->assertJsonPath('data.status_counts.CLOSED', 1)
            ->assertJsonPath('data.status_counts.READY', 0)
            ->assertJsonPath('data.table_counts.total', 4)
            ->assertJsonPath('data.table_counts.free', 2)
            ->assertJsonPath('data.table_counts.occupied', 1)
            ->assertJsonPath('data.table_counts.needs_cleaning', 1)
            ->assertJsonPath('data.top_dishes.0.dish_name', '招牌牛肉饭')
            ->assertJsonPath('data.top_dishes.0.quantity', 3)
            ->assertJsonPath('data.top_dishes.0.amount', 5400)
            ->assertJsonPath('data.top_dishes.1.dish_name', '酸梅汤');
    }

    public function test_dashboard_requires_reports_permission_and_store_membership(): void
    {
        [$store, $manager] = $this->makeStaff(StoreRole::Manager);
        [, $cashier] = $this->makeStaff(StoreRole::Cashier, $store);
        $otherStore = Store::factory()->create();

        $this->apiActingAs($cashier)->getJson('/api/store/dashboard?store_id='.$store->getKey())
            ->assertForbidden()
            ->assertJsonPath('code', 40300);
        $this->apiActingAs($manager)->getJson('/api/store/dashboard?store_id='.$otherStore->getKey())
            ->assertNotFound()
            ->assertJsonPath('code', 40400);
        $this->apiActingAs($manager)->getJson('/api/store/dashboard')
            ->assertStatus(422)
            ->assertJsonPath('code', 42200)
            ->assertJsonStructure(['data' => ['errors' => ['store_id']]]);
    }

    private function makeOrder(
        Store $store,
        User $user,
        OrderStatus $status,
        int $amount,
        bool $paid = true,
    ): Order {
        return Order::factory()->for($store)->for($user)->create([
            'status' => $status,
            'total_amount' => $amount,
            'pay_amount' => $amount,
            'paid_amount' => $paid ? $amount : 0,
            'paid_at' => $paid ? now() : null,
            'expire_at' => now()->addMinutes(15),
        ]);
    }

    private function addItem(Order $order, string $dishName, int $quantity, int $amount): void
    {
        OrderItem::query()->create([
            'order_id' => $order->getKey(),
            'store_id' => $order->store_id,
            'dish_id' => 1,
            'sku_id' => 1,
            'dish_name' => $dishName,
            'spec_name' => '默认',
            'unit_price' => intdiv($amount, $quantity),
            'quantity' => $quantity,
            'amount' => $amount,
            'attrs' => null,
            'created_at' => now(),
        ]);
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
