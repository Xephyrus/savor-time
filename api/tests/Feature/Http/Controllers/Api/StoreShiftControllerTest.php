<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\ErrorCode;
use App\Enums\OrderStatus;
use App\Enums\StoreRole;
use App\Models\Order;
use App\Models\Store;
use App\Models\StoreShift;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class StoreShiftControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_shift_lifecycle_saves_summary_snapshot_and_allows_next_shift(): void
    {
        $this->travelTo('2026-12-18 09:00:00');
        [$store, $cashier] = $this->makeStaff(StoreRole::Cashier);
        $customer = User::factory()->create();

        $this->apiActingAs($cashier)->getJson('/api/store/shifts/current?store_id='.$store->getKey())
            ->assertOk()
            ->assertJsonPath('data', null);
        $opened = $this->apiActingAs($cashier)->postJson('/api/store/shifts/open', [
            'store_id' => $store->getKey(),
            'note' => '  早班  ',
        ])->assertCreated()
            ->assertJsonPath('data.status', StoreShift::STATUS_OPEN)
            ->assertJsonPath('data.status_label', '当班中')
            ->assertJsonPath('data.opening_note', '早班')
            ->assertJsonPath('data.opened_by.id', $cashier->getKey())
            ->assertJsonPath('data.closed_by', null)
            ->assertJsonPath('data.summary.orders_count', 0);
        $shiftId = (int) $opened->json('data.id');

        $this->apiActingAs($cashier)->postJson('/api/store/shifts/open', [
            'store_id' => $store->getKey(),
        ])->assertStatus(400)->assertJsonPath('code', ErrorCode::BadRequest->value);

        $this->travelTo('2026-12-18 09:10:00');
        Order::factory()->for($store)->for($customer)->create([
            'status' => OrderStatus::Completed,
            'total_amount' => 5000,
            'pay_amount' => 5000,
            'paid_amount' => 5000,
            'paid_at' => now(),
            'completed_at' => now(),
        ]);
        $this->travelTo('2026-12-18 09:20:00');
        Order::factory()->for($store)->for($customer)->create([
            'status' => OrderStatus::Refunded,
            'total_amount' => 3000,
            'pay_amount' => 3000,
            'paid_amount' => 3000,
            'refund_amount' => 500,
            'paid_at' => now(),
        ]);

        $this->apiActingAs($cashier)->getJson('/api/store/shifts/current?store_id='.$store->getKey())
            ->assertOk()
            ->assertJsonPath('data.id', $shiftId)
            ->assertJsonPath('data.summary.orders_count', 2)
            ->assertJsonPath('data.summary.completed_orders_count', 1)
            ->assertJsonPath('data.summary.paid_amount', 8000)
            ->assertJsonPath('data.summary.refund_amount', 500)
            ->assertJsonPath('data.summary.net_amount', 7500);

        $this->travelTo('2026-12-18 10:00:00');
        $this->apiActingAs($cashier)->postJson("/api/store/shifts/{$shiftId}/close", [
            'note' => '  交班完成  ',
        ])->assertOk()
            ->assertJsonPath('data.status', StoreShift::STATUS_CLOSED)
            ->assertJsonPath('data.status_label', '已结束')
            ->assertJsonPath('data.closed_by.id', $cashier->getKey())
            ->assertJsonPath('data.closing_note', '交班完成')
            ->assertJsonPath('data.summary.orders_count', 2)
            ->assertJsonPath('data.summary.paid_amount', 8000)
            ->assertJsonPath('data.summary.refund_amount', 500)
            ->assertJsonPath('data.summary.net_amount', 7500);
        $this->assertDatabaseHas('store_shifts', [
            'id' => $shiftId,
            'status' => StoreShift::STATUS_CLOSED,
            'closed_by_user_id' => $cashier->getKey(),
            'closing_note' => '交班完成',
        ]);

        $this->apiActingAs($cashier)->postJson("/api/store/shifts/{$shiftId}/close")
            ->assertStatus(400)
            ->assertJsonPath('code', ErrorCode::BadRequest->value);
        $this->apiActingAs($cashier)->getJson('/api/store/shifts/current?store_id='.$store->getKey())
            ->assertOk()
            ->assertJsonPath('data', null);
        $this->apiActingAs($cashier)->getJson('/api/store/shifts?store_id='.$store->getKey())
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.id', $shiftId)
            ->assertJsonPath('data.items.0.closed_by.name', $cashier->name)
            ->assertJsonPath('data.items.0.summary.net_amount', 7500);

        $next = $this->apiActingAs($cashier)->postJson('/api/store/shifts/open', [
            'store_id' => $store->getKey(),
        ])->assertCreated();
        $this->assertNotSame($shiftId, (int) $next->json('data.id'));
    }

    public function test_shift_endpoints_require_staff_scope_and_validate_notes(): void
    {
        $this->travelTo('2026-12-18 09:00:00');
        [$store, $owner] = $this->makeStaff(StoreRole::Owner);
        [$otherStore, $otherOwner] = $this->makeStaff(StoreRole::Owner);
        $customer = User::factory()->create();

        $this->getJson('/api/store/shifts/current?store_id='.$store->getKey())->assertUnauthorized();
        $this->apiActingAs($customer)->getJson('/api/store/shifts/current?store_id='.$store->getKey())
            ->assertNotFound();
        $this->apiActingAs($owner)->postJson('/api/store/shifts/open', [
            'store_id' => $otherStore->getKey(),
        ])->assertNotFound()->assertJsonPath('code', ErrorCode::NotFound->value);
        $this->apiActingAs($owner)->getJson('/api/store/shifts?store_id='.$otherStore->getKey())
            ->assertNotFound();

        $otherShift = $this->apiActingAs($otherOwner)->postJson('/api/store/shifts/open', [
            'store_id' => $otherStore->getKey(),
        ])->assertCreated();
        $this->apiActingAs($owner)->postJson('/api/store/shifts/'.$otherShift->json('data.id').'/close')
            ->assertNotFound();
        $this->apiActingAs($otherOwner)->postJson('/api/store/shifts/open', [
            'store_id' => $otherStore->getKey(),
            'note' => str_repeat('长', 256),
        ])->assertUnprocessable()->assertJsonStructure(['data' => ['errors' => ['note']]]);
    }

    /**
     * @return array{0: Store, 1: User}
     */
    private function makeStaff(StoreRole $role): array
    {
        $store = Store::factory()->create();
        $user = User::factory()->create();
        StoreUser::factory()->for($store)->for($user)->create(['role' => $role]);

        return [$store, $user];
    }
}
