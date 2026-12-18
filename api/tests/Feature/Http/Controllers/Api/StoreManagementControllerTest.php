<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\StoreRole;
use App\Models\Store;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class StoreManagementControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_owner_can_read_and_update_store_profile_and_menu_returns_formatted_hours(): void
    {
        [$store, $owner] = $this->makeStaff(StoreRole::Owner);

        $this->apiActingAs($owner)->getJson('/api/store/profile?store_id='.$store->getKey())
            ->assertOk()
            ->assertJsonPath('data.id', $store->getKey())
            ->assertJsonPath('data.name', $store->name)
            ->assertJsonPath('data.business_hours', '10:00 - 22:00');

        $this->apiActingAs($owner)->patchJson('/api/store/profile', [
            'store_id' => $store->getKey(),
            'name' => '好食光 · 新名字',
            'contact_phone' => '13800000000',
            'address' => '幸福路 88 号',
            'banner_url' => 'https://cdn.example.com/banner.jpg',
            'business_hours_open' => '09:30',
            'business_hours_close' => '21:30',
        ])->assertOk()
            ->assertJsonPath('data.name', '好食光 · 新名字')
            ->assertJsonPath('data.contact_phone', '13800000000')
            ->assertJsonPath('data.address', '幸福路 88 号')
            ->assertJsonPath('data.banner_url', 'https://cdn.example.com/banner.jpg')
            ->assertJsonPath('data.business_hours_open', '09:30')
            ->assertJsonPath('data.business_hours_close', '21:30')
            ->assertJsonPath('data.business_hours', '09:30 - 21:30');
        $this->assertDatabaseHas('stores', [
            'id' => $store->getKey(),
            'name' => '好食光 · 新名字',
            'address' => '幸福路 88 号',
            'banner_url' => 'https://cdn.example.com/banner.jpg',
        ]);
        $this->assertSame(['open' => '09:30', 'close' => '21:30'], $store->fresh()->business_hours);

        $this->getJson('/api/menu?store_id='.$store->getKey())
            ->assertOk()
            ->assertJsonPath('data.store.name', '好食光 · 新名字')
            ->assertJsonPath('data.store.banner_url', 'https://cdn.example.com/banner.jpg')
            ->assertJsonPath('data.store.business_hours', '09:30 - 21:30');
    }

    public function test_owner_can_create_new_store_and_becomes_its_owner(): void
    {
        [$store, $owner] = $this->makeStaff(StoreRole::Owner);

        $response = $this->apiActingAs($owner)->postJson('/api/stores', [
            'name' => '好食光二店',
            'contact_phone' => '13900000000',
            'address' => '春晖路 18 号',
            'business_hours_open' => '10:30',
            'business_hours_close' => '20:30',
        ])->assertCreated()
            ->assertJsonPath('data.store.name', '好食光二店')
            ->assertJsonPath('data.store.business_hours', '10:30 - 20:30')
            ->assertJsonPath('data.role', StoreRole::Owner->value);
        $newStoreId = (int) $response->json('data.store.id');
        $this->assertNotSame($store->getKey(), $newStoreId);
        $this->assertDatabaseHas('stores', ['id' => $newStoreId, 'name' => '好食光二店', 'status' => 1]);
        $this->assertDatabaseHas('store_users', [
            'store_id' => $newStoreId,
            'user_id' => $owner->getKey(),
            'role' => StoreRole::Owner->value,
            'status' => 1,
        ]);

        $this->apiActingAs($owner)->getJson('/api/admin/auth/me')
            ->assertOk()
            ->assertJsonCount(2, 'data.memberships')
            ->assertJsonFragment(['store_id' => $newStoreId, 'role' => StoreRole::Owner->value]);
        $this->apiActingAs($owner)->getJson('/api/store/profile?store_id='.$newStoreId)
            ->assertOk()
            ->assertJsonPath('data.name', '好食光二店');
    }

    public function test_store_management_requires_owner_permission_and_scope(): void
    {
        [$store, $owner] = $this->makeStaff(StoreRole::Owner);
        [, $manager] = $this->makeStaff(StoreRole::Manager, $store);
        [, $cashier] = $this->makeStaff(StoreRole::Cashier, $store);
        $otherStore = Store::factory()->create();
        $otherOwner = User::factory()->create();
        StoreUser::factory()->for($otherStore)->for($otherOwner)->create(['role' => StoreRole::Owner]);

        $this->apiActingAs($manager)->getJson('/api/store/profile?store_id='.$store->getKey())
            ->assertForbidden()
            ->assertJsonPath('code', 40300);
        $this->apiActingAs($cashier)->postJson('/api/stores', ['name' => '越权门店'])
            ->assertForbidden()
            ->assertJsonPath('code', 40300);
        $this->apiActingAs($owner)->patchJson('/api/store/profile', [
            'store_id' => $otherStore->getKey(),
            'name' => '越权修改',
        ])->assertNotFound()->assertJsonPath('code', 40400);
        $this->assertNotSame('越权修改', $otherStore->fresh()->name);
        $this->assertDatabaseCount('stores', 2);
    }

    public function test_store_creation_and_profile_validation(): void
    {
        [$store, $owner] = $this->makeStaff(StoreRole::Owner);

        $this->apiActingAs($owner)->postJson('/api/stores', [
            'business_hours_open' => '09:00',
        ])->assertStatus(422)->assertJsonStructure(['data' => ['errors' => ['name']]]);
        $this->apiActingAs($owner)->postJson('/api/stores', [
            'name' => '坏时间门店',
            'business_hours_open' => '25:00',
            'business_hours_close' => '21:00',
        ])->assertStatus(422)->assertJsonStructure(['data' => ['errors' => ['business_hours_open']]]);
        $this->apiActingAs($owner)->patchJson('/api/store/profile', [
            'store_id' => $store->getKey(),
            'business_hours_open' => '09:00',
        ])->assertStatus(422)->assertJsonStructure(['data' => ['errors' => ['business_hours_close']]]);
        $this->assertDatabaseCount('stores', 1);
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
