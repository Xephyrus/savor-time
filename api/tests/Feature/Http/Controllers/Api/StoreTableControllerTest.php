<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\StoreRole;
use App\Enums\TableStatus;
use App\Models\DiningTable;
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
