<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\StoreRole;
use App\Models\MemberAccount;
use App\Models\MemberPointTransaction;
use App\Models\Store;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class MemberPointControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_customer_can_read_points_and_staff_can_adjust_with_audit_trail(): void
    {
        [$store, $owner] = $this->makeStaff(StoreRole::Owner);
        $customer = User::factory()->create();

        $this->getJson('/api/member/points?store_id='.$store->getKey())->assertUnauthorized();
        $this->apiActingAs($customer)->getJson('/api/member/points?store_id='.$store->getKey())
            ->assertOk()
            ->assertJsonPath('data.points', 0)
            ->assertJsonPath('data.lifetime_points', 0)
            ->assertJsonCount(0, 'data.transactions');

        $this->apiActingAs($owner)->postJson('/api/store/members/points/adjust', [
            'store_id' => $store->getKey(),
            'user_id' => $customer->getKey(),
            'points_delta' => 100,
            'remark' => '开业活动赠分',
        ])->assertOk()
            ->assertJsonPath('data.points', 100)
            ->assertJsonPath('data.lifetime_points', 100);
        $this->assertDatabaseHas('member_accounts', [
            'store_id' => $store->getKey(),
            'user_id' => $customer->getKey(),
            'points' => 100,
            'lifetime_points' => 100,
        ]);
        $this->assertDatabaseHas('member_point_transactions', [
            'store_id' => $store->getKey(),
            'user_id' => $customer->getKey(),
            'points' => 100,
            'type' => MemberPointTransaction::TYPE_ADMIN_ADJUST,
            'remark' => '开业活动赠分',
        ]);

        $this->apiActingAs($owner)->postJson('/api/store/members/points/adjust', [
            'store_id' => $store->getKey(),
            'user_id' => $customer->getKey(),
            'points_delta' => -30,
            'remark' => '人工核减',
        ])->assertOk()->assertJsonPath('data.points', 70)->assertJsonPath('data.lifetime_points', 100);
        $this->assertDatabaseCount('member_point_transactions', 2);

        $this->apiActingAs($owner)->postJson('/api/store/members/points/adjust', [
            'store_id' => $store->getKey(),
            'user_id' => $customer->getKey(),
            'points_delta' => -100,
        ])->assertStatus(422)->assertJsonPath('code', 42240);
        $this->assertSame(70, MemberAccount::query()->firstOrFail()->points);

        $this->apiActingAs($customer)->getJson('/api/member/points?store_id='.$store->getKey())
            ->assertOk()
            ->assertJsonPath('data.points', 70)
            ->assertJsonPath('data.lifetime_points', 100)
            ->assertJsonCount(2, 'data.transactions')
            ->assertJsonPath('data.transactions.0.points', -30)
            ->assertJsonPath('data.transactions.0.type_label', '门店调整积分');
    }

    public function test_adjustment_requires_marketing_permission_and_store_scope(): void
    {
        [$store, $owner] = $this->makeStaff(StoreRole::Owner);
        $customer = User::factory()->create();
        [, $cashier] = $this->makeStaff(StoreRole::Cashier, $store);
        $otherStore = Store::factory()->create();
        $otherOwner = User::factory()->create();
        StoreUser::factory()->for($otherStore)->for($otherOwner)->create(['role' => StoreRole::Owner]);
        $payload = [
            'store_id' => $store->getKey(),
            'user_id' => $customer->getKey(),
            'points_delta' => 50,
        ];

        $this->apiActingAs($cashier)->postJson('/api/store/members/points/adjust', $payload)
            ->assertForbidden()
            ->assertJsonPath('code', 40300);
        $this->apiActingAs($otherOwner)->postJson('/api/store/members/points/adjust', $payload)
            ->assertNotFound()
            ->assertJsonPath('code', 40400);
        $this->assertDatabaseCount('member_accounts', 0);
        $this->assertDatabaseCount('member_point_transactions', 0);
        $this->apiActingAs($owner)->postJson('/api/store/members/points/adjust', $payload)->assertOk();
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
