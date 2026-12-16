<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\StoreRole;
use App\Models\Store;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class StoreStaffControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_owner_can_list_staff_and_only_staff_managers_have_access(): void
    {
        [$store, $owner] = $this->makeStaff(StoreRole::Owner);
        [, $cashierMembership] = $this->makeStaff(StoreRole::Cashier, $store);

        $this->apiActingAs($owner)->getJson('/api/store/staff?store_id='.$store->getKey())
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonFragment([
                'role' => StoreRole::Owner->value,
                'role_label' => '门店所有者',
                'is_self' => true,
                'status' => 1,
            ])
            ->assertJsonFragment([
                'id' => $cashierMembership->getKey(),
                'role' => StoreRole::Cashier->value,
                'is_self' => false,
            ]);

        [, $manager] = $this->makeStaff(StoreRole::Manager, $store);
        $this->apiActingAs($manager)->getJson('/api/store/staff?store_id='.$store->getKey())
            ->assertForbidden()
            ->assertJsonPath('code', 40300);

        $otherStore = Store::factory()->create();
        $this->apiActingAs($owner)->getJson('/api/store/staff?store_id='.$otherStore->getKey())
            ->assertNotFound()
            ->assertJsonPath('code', 40400);
    }

    public function test_owner_can_create_staff_account_which_can_login(): void
    {
        [$store, $owner] = $this->makeStaff(StoreRole::Owner);

        $response = $this->apiActingAs($owner)->postJson('/api/store/staff', [
            'store_id' => $store->getKey(),
            'name' => '新收银员',
            'email' => 'Cashier@Example.test ',
            'password' => 'secret-pass-001',
            'role' => StoreRole::Cashier->value,
        ]);
        $response->assertCreated()
            ->assertJsonPath('data.name', '新收银员')
            ->assertJsonPath('data.email', 'cashier@example.test')
            ->assertJsonPath('data.role', StoreRole::Cashier->value)
            ->assertJsonPath('data.status', 1)
            ->assertJsonMissingPath('data.password');
        $this->assertDatabaseHas('users', ['email' => 'cashier@example.test', 'name' => '新收银员']);
        $this->assertDatabaseHas('store_users', [
            'store_id' => $store->getKey(),
            'user_id' => $response->json('data.user_id'),
            'role' => StoreRole::Cashier->value,
        ]);

        $this->postJson('/api/admin/auth/login', [
            'email' => 'cashier@example.test',
            'password' => 'secret-pass-001',
        ])->assertOk()
            ->assertJsonPath('data.memberships.0.role', StoreRole::Cashier->value)
            ->assertJsonPath('data.memberships.0.store_id', $store->getKey());

        $this->apiActingAs($owner)->postJson('/api/store/staff', [
            'store_id' => $store->getKey(),
            'name' => '重复账号',
            'email' => 'cashier@example.test',
            'password' => 'secret-pass-002',
            'role' => StoreRole::Kitchen->value,
        ])->assertStatus(422)->assertJsonStructure(['data' => ['errors' => ['email']]]);
    }

    public function test_owner_can_change_role_or_disable_membership_but_last_owner_is_protected(): void
    {
        [$store, $owner] = $this->makeStaff(StoreRole::Owner);
        [, $membership] = $this->makeStaff(StoreRole::Cashier, $store);

        $this->apiActingAs($owner)->patchJson("/api/store/staff/{$membership->getKey()}", [
            'role' => StoreRole::Manager->value,
            'status' => 0,
        ])->assertOk()
            ->assertJsonPath('data.role', StoreRole::Manager->value)
            ->assertJsonPath('data.status', 0);
        $this->assertDatabaseHas('store_users', ['id' => $membership->getKey(), 'role' => 'manager', 'status' => 0]);

        $ownMembership = StoreUser::query()->where('user_id', $owner->getKey())->firstOrFail();
        $this->apiActingAs($owner)->patchJson("/api/store/staff/{$ownMembership->getKey()}", [
            'role' => StoreRole::Manager->value,
        ])->assertStatus(409)->assertJsonPath('code', 40990);
        $this->apiActingAs($owner)->deleteJson("/api/store/staff/{$ownMembership->getKey()}")
            ->assertStatus(409)
            ->assertJsonPath('code', 40990);

        $secondOwner = User::factory()->create(['email' => 'second-owner@example.test']);
        $secondMembership = StoreUser::factory()->for($store)->for($secondOwner)->create(['role' => StoreRole::Owner]);
        $this->apiActingAs($owner)->patchJson("/api/store/staff/{$ownMembership->getKey()}", [
            'role' => StoreRole::Manager->value,
        ])->assertOk();
        $this->apiActingAs($owner)->getJson('/api/store/staff?store_id='.$store->getKey())
            ->assertForbidden();
        $this->apiActingAs($secondOwner)->deleteJson("/api/store/staff/{$membership->getKey()}")
            ->assertOk();
        $this->assertDatabaseMissing('store_users', ['id' => $membership->getKey()]);
        $this->assertDatabaseHas('store_users', ['id' => $secondMembership->getKey()]);
    }

    public function test_staff_management_is_scoped_to_the_actors_store(): void
    {
        [$store, $owner] = $this->makeStaff(StoreRole::Owner);
        $otherStore = Store::factory()->create();
        [, $otherMembership] = $this->makeStaff(StoreRole::Cashier, $otherStore);

        $this->apiActingAs($owner)->patchJson("/api/store/staff/{$otherMembership->getKey()}", [
            'role' => StoreRole::Owner->value,
        ])->assertNotFound()->assertJsonPath('code', 40400);
        $this->apiActingAs($owner)->deleteJson("/api/store/staff/{$otherMembership->getKey()}")
            ->assertNotFound()
            ->assertJsonPath('code', 40400);
        $this->assertDatabaseHas('store_users', [
            'id' => $otherMembership->getKey(),
            'store_id' => $otherStore->getKey(),
            'role' => StoreRole::Cashier->value,
        ]);
        $this->assertNotSame($otherStore->getKey(), $store->getKey());
    }

    /**
     * @return array{0: Store, 1: User, 2: StoreUser}
     */
    private function makeStaff(StoreRole $role, ?Store $store = null): array
    {
        $store ??= Store::factory()->create();
        $user = User::factory()->create();
        $membership = StoreUser::factory()->for($store)->for($user)->create(['role' => $role]);

        return [$store, $user, $membership];
    }
}
