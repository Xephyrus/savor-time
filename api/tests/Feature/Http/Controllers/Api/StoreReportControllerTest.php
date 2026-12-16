<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Enums\StoreRole;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Store;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StoreReportControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_report_aggregates_date_range_revenue_refunds_daily_series_and_top_dishes(): void
    {
        $this->travelTo('2026-12-16 12:00:00');
        [$store, $manager] = $this->makeStaff(StoreRole::Manager);
        $customer = User::factory()->create();
        $dayOne = '2026-12-15 10:00:00';
        $dayTwo = '2026-12-16 10:00:00';
        $paidOne = $this->makeOrder($store, $customer, OrderStatus::Paid, 3600, $dayOne, $dayOne);
        $completedOne = $this->makeOrder($store, $customer, OrderStatus::Completed, 1800, $dayOne, $dayOne);
        $paidTwo = $this->makeOrder($store, $customer, OrderStatus::Paid, 1800, $dayTwo, $dayTwo);
        $refundedTwo = $this->makeOrder($store, $customer, OrderStatus::Refunded, 900, $dayTwo, $dayTwo, 900);
        $waitPay = Order::factory()->for($store)->for($customer)->create([
            'status' => OrderStatus::WaitPay,
            'total_amount' => 1000,
            'pay_amount' => 1000,
            'paid_amount' => 0,
            'paid_at' => null,
        ]);
        DB::table('orders')->where('id', $waitPay->getKey())->update(['created_at' => $dayTwo]);
        $this->addItem($paidOne, '招牌牛肉饭', 2, 3600);
        $this->addItem($completedOne, '酸梅汤', 1, 1800);
        $this->addItem($paidTwo, '招牌牛肉饭', 1, 1800);
        $this->addItem($refundedTwo, '酸梅汤', 1, 900);

        $this->apiActingAs($manager)->getJson(
            '/api/store/reports?store_id='.$store->getKey().'&start_date=2026-12-15&end_date=2026-12-16',
        )
            ->assertOk()
            ->assertJsonPath('data.start_date', '2026-12-15')
            ->assertJsonPath('data.end_date', '2026-12-16')
            ->assertJsonPath('data.summary.order_count', 5)
            ->assertJsonPath('data.summary.paid_order_count', 4)
            ->assertJsonPath('data.summary.revenue_amount', 8100)
            ->assertJsonPath('data.summary.refund_amount', 900)
            ->assertJsonPath('data.summary.net_revenue_amount', 7200)
            ->assertJsonPath('data.summary.average_ticket_amount', 2025)
            ->assertJsonPath('data.summary.refund_order_count', 1)
            ->assertJsonPath('data.status_counts.PAID', 2)
            ->assertJsonPath('data.status_counts.COMPLETED', 1)
            ->assertJsonPath('data.status_counts.REFUNDED', 1)
            ->assertJsonPath('data.status_counts.WAIT_PAY', 1)
            ->assertJsonPath('data.status_counts.CLOSED', 0)
            ->assertJsonCount(2, 'data.daily')
            ->assertJsonPath('data.daily.0.date', '2026-12-15')
            ->assertJsonPath('data.daily.0.order_count', 2)
            ->assertJsonPath('data.daily.0.paid_order_count', 2)
            ->assertJsonPath('data.daily.0.revenue_amount', 5400)
            ->assertJsonPath('data.daily.0.refund_amount', 0)
            ->assertJsonPath('data.daily.1.date', '2026-12-16')
            ->assertJsonPath('data.daily.1.order_count', 3)
            ->assertJsonPath('data.daily.1.paid_order_count', 2)
            ->assertJsonPath('data.daily.1.revenue_amount', 2700)
            ->assertJsonPath('data.daily.1.refund_amount', 900)
            ->assertJsonPath('data.top_dishes.0.dish_name', '招牌牛肉饭')
            ->assertJsonPath('data.top_dishes.0.quantity', 3)
            ->assertJsonPath('data.top_dishes.0.amount', 5400)
            ->assertJsonPath('data.top_dishes.1.dish_name', '酸梅汤')
            ->assertJsonPath('data.top_dishes.1.quantity', 2);
    }

    public function test_report_validates_dates_and_requires_reports_permission(): void
    {
        [$store, $manager] = $this->makeStaff(StoreRole::Manager);
        [, $cashier] = $this->makeStaff(StoreRole::Cashier, $store);
        $otherStore = Store::factory()->create();

        $this->apiActingAs($cashier)->getJson('/api/store/reports?store_id='.$store->getKey())
            ->assertForbidden()
            ->assertJsonPath('code', 40300);
        $this->apiActingAs($manager)->getJson('/api/store/reports?store_id='.$otherStore->getKey())
            ->assertNotFound()
            ->assertJsonPath('code', 40400);
        $this->apiActingAs($manager)->getJson(
            '/api/store/reports?store_id='.$store->getKey().'&start_date=2026-12-16&end_date=2026-12-15',
        )->assertStatus(422)->assertJsonStructure(['data' => ['errors' => ['end_date']]]);
        $this->apiActingAs($manager)->getJson(
            '/api/store/reports?store_id='.$store->getKey().'&start_date=2026-12-16',
        )->assertStatus(422)->assertJsonStructure(['data' => ['errors' => ['end_date']]]);
        $this->apiActingAs($manager)->getJson(
            '/api/store/reports?store_id='.$store->getKey().'&start_date=2025-01-01&end_date=2026-12-31',
        )->assertStatus(422)->assertJsonStructure(['data' => ['errors' => ['end_date']]]);

        $this->apiActingAs($manager)->getJson('/api/store/reports?store_id='.$store->getKey())
            ->assertOk()
            ->assertJsonCount(7, 'data.daily');
    }

    private function makeOrder(
        Store $store,
        User $customer,
        OrderStatus $status,
        int $amount,
        string $paidAt,
        string $createdAt,
        int $refundAmount = 0,
    ): Order {
        $order = Order::factory()->for($store)->for($customer)->create([
            'status' => $status,
            'total_amount' => $amount,
            'pay_amount' => $amount,
            'paid_amount' => $amount,
            'refund_amount' => $refundAmount,
            'paid_at' => $paidAt,
            'expire_at' => now()->addMinutes(15),
        ]);
        DB::table('orders')->where('id', $order->getKey())->update(['created_at' => $createdAt]);

        return $order;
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
