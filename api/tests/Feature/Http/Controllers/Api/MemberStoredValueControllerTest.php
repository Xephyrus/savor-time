<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\ErrorCode;
use App\Enums\StoreRole;
use App\Models\MemberAccount;
use App\Models\MemberStoredValueTransaction;
use App\Models\Store;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class MemberStoredValueControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_customer_can_read_stored_value_and_staff_can_adjust_with_audit_trail(): void
    {
        [$store, $owner] = $this->makeStaff(StoreRole::Owner);
        $customer = User::factory()->create();

        $this->getJson('/api/member/stored-value?store_id='.$store->getKey())->assertUnauthorized();
        $this->apiActingAs($customer)->getJson('/api/member/stored-value?store_id='.$store->getKey())
            ->assertOk()
            ->assertJsonPath('data.balance', 0)
            ->assertJsonPath('data.lifetime_received', 0)
            ->assertJsonCount(0, 'data.transactions');

        $this->apiActingAs($owner)->postJson('/api/store/members/stored-value/adjust', [
            'store_id' => $store->getKey(),
            'user_id' => $customer->getKey(),
            'amount_delta' => 5000,
            'remark' => ' 前台现金充值 ',
        ])->assertOk()
            ->assertJsonPath('data.balance', 5000)
            ->assertJsonPath('data.lifetime_received', 5000);
        $this->assertDatabaseHas('member_accounts', [
            'store_id' => $store->getKey(),
            'user_id' => $customer->getKey(),
            'stored_value_balance' => 5000,
            'lifetime_stored_value' => 5000,
        ]);
        $this->assertDatabaseHas('member_stored_value_transactions', [
            'store_id' => $store->getKey(),
            'user_id' => $customer->getKey(),
            'amount' => 5000,
            'type' => MemberStoredValueTransaction::TYPE_ADMIN_ADJUST,
            'remark' => '前台现金充值',
        ]);

        $this->apiActingAs($owner)->postJson('/api/store/members/stored-value/adjust', [
            'store_id' => $store->getKey(),
            'user_id' => $customer->getKey(),
            'amount_delta' => -1200,
            'remark' => '人工扣减',
        ])->assertOk()->assertJsonPath('data.balance', 3800)->assertJsonPath('data.lifetime_received', 5000);
        $this->assertDatabaseCount('member_stored_value_transactions', 2);

        $this->apiActingAs($owner)->postJson('/api/store/members/stored-value/adjust', [
            'store_id' => $store->getKey(),
            'user_id' => $customer->getKey(),
            'amount_delta' => -4000,
        ])->assertStatus(422)->assertJsonPath('code', ErrorCode::InsufficientStoredValue->value);
        $this->assertSame(3800, MemberAccount::query()->firstOrFail()->stored_value_balance);

        $this->apiActingAs($customer)->getJson('/api/member/stored-value?store_id='.$store->getKey())
            ->assertOk()
            ->assertJsonPath('data.balance', 3800)
            ->assertJsonPath('data.lifetime_received', 5000)
            ->assertJsonCount(2, 'data.transactions')
            ->assertJsonPath('data.transactions.0.amount', -1200)
            ->assertJsonPath('data.transactions.0.type_label', '门店调整储值');
    }

    public function test_stored_value_adjustment_requires_marketing_permission_scope_and_nonzero_delta(): void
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
            'amount_delta' => 1000,
        ];

        $this->apiActingAs($cashier)->postJson('/api/store/members/stored-value/adjust', $payload)
            ->assertForbidden()
            ->assertJsonPath('code', 40300);
        $this->apiActingAs($otherOwner)->postJson('/api/store/members/stored-value/adjust', $payload)
            ->assertNotFound()
            ->assertJsonPath('code', 40400);
        $this->apiActingAs($owner)->postJson('/api/store/members/stored-value/adjust', [
            ...$payload,
            'amount_delta' => 0,
        ])->assertUnprocessable()->assertJsonStructure(['data' => ['errors' => ['amount_delta']]]);
        $this->assertDatabaseCount('member_accounts', 0);
        $this->assertDatabaseCount('member_stored_value_transactions', 0);
        $this->apiActingAs($owner)->postJson('/api/store/members/stored-value/adjust', $payload)->assertOk();
    }

    public function test_staff_can_list_member_accounts_with_keyword_and_scope(): void
    {
        [$store, $owner] = $this->makeStaff(StoreRole::Owner);
        [, $cashier] = $this->makeStaff(StoreRole::Cashier, $store);
        $alice = User::factory()->create(['nickname' => '小满', 'name' => 'Alice']);
        $bob = User::factory()->create(['nickname' => '阿青', 'name' => 'Bob']);
        MemberAccount::factory()->create([
            'store_id' => $store->getKey(),
            'user_id' => $alice->getKey(),
            'points' => 100,
            'stored_value_balance' => 5000,
        ]);
        MemberAccount::factory()->create([
            'store_id' => $store->getKey(),
            'user_id' => $bob->getKey(),
            'stored_value_balance' => 200,
        ]);

        $this->getJson('/api/store/members?store_id='.$store->getKey())->assertUnauthorized();
        $this->apiActingAs($cashier)->getJson('/api/store/members?store_id='.$store->getKey())
            ->assertForbidden()
            ->assertJsonPath('code', 40300);
        $this->apiActingAs($owner)->getJson('/api/store/members?store_id='.$store->getKey().'&keyword=小满')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.user_id', $alice->getKey())
            ->assertJsonPath('data.items.0.nickname', '小满')
            ->assertJsonPath('data.items.0.points', 100)
            ->assertJsonPath('data.items.0.stored_value_balance', 5000);
        $this->apiActingAs($owner)->getJson('/api/store/members?store_id='.$store->getKey().'&per_page=1')
            ->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.per_page', 1)
            ->assertJsonCount(1, 'data.items');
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
