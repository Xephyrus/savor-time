<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\CouponType;
use App\Enums\StoreRole;
use App\Models\Coupon;
use App\Models\Store;
use App\Models\StoreUser;
use App\Models\User;
use App\Models\UserCoupon;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class StoreCouponControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_manager_can_create_list_update_and_delete_coupon(): void
    {
        [$store, $manager] = $this->makeStaff(StoreRole::Manager);

        $created = $this->apiActingAs($manager)->postJson('/api/store/coupons', [
            'store_id' => $store->getKey(),
            'name' => '午餐满减券',
            'amount' => 500,
            'min_order_amount' => 2000,
            'total_quantity' => 2,
            'per_user_limit' => 1,
            'starts_at' => '2026-12-16 00:00:00',
            'ends_at' => '2026-12-31 23:59:59',
            'status' => 1,
        ])->assertCreated()
            ->assertJsonPath('data.name', '午餐满减券')
            ->assertJsonPath('data.type', CouponType::Fixed->value)
            ->assertJsonPath('data.type_label', '满减券')
            ->assertJsonPath('data.amount', 500)
            ->assertJsonPath('data.min_order_amount', 2000)
            ->assertJsonPath('data.total_quantity', 2)
            ->assertJsonPath('data.issued_count', 0)
            ->assertJsonPath('data.remaining_count', 2);
        $couponId = (int) $created->json('data.id');
        $this->assertDatabaseHas('coupons', [
            'id' => $couponId,
            'store_id' => $store->getKey(),
            'name' => '午餐满减券',
            'amount' => 500,
            'min_order_amount' => 2000,
        ]);

        $this->apiActingAs($manager)->getJson('/api/store/coupons?store_id='.$store->getKey())
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $couponId);
        $this->apiActingAs($manager)->patchJson("/api/store/coupons/{$couponId}", [
            'name' => '午餐立减券',
            'amount' => 600,
            'status' => 0,
        ])->assertOk()
            ->assertJsonPath('data.name', '午餐立减券')
            ->assertJsonPath('data.amount', 600)
            ->assertJsonPath('data.status', 0);
        $this->assertDatabaseHas('coupons', ['id' => $couponId, 'name' => '午餐立减券', 'amount' => 600, 'status' => 0]);

        $this->apiActingAs($manager)->deleteJson("/api/store/coupons/{$couponId}")->assertOk();
        $this->assertDatabaseMissing('coupons', ['id' => $couponId]);
    }

    public function test_coupon_with_claims_cannot_be_deleted_and_permissions_are_scoped(): void
    {
        [$store, $manager] = $this->makeStaff(StoreRole::Manager);
        $coupon = Coupon::factory()->for($store)->create();
        $claimed = UserCoupon::factory()->create([
            'coupon_id' => $coupon->getKey(),
            'store_id' => $store->getKey(),
            'user_id' => User::factory()->create()->getKey(),
        ]);
        $otherStore = Store::factory()->create();
        $otherCoupon = Coupon::factory()->for($otherStore)->create();

        $this->apiActingAs($manager)->deleteJson("/api/store/coupons/{$coupon->getKey()}")
            ->assertStatus(409)
            ->assertJsonPath('code', 40991);
        $this->assertDatabaseHas('coupons', ['id' => $coupon->getKey()]);
        $this->assertDatabaseHas('user_coupons', ['id' => $claimed->getKey()]);

        $this->apiActingAs($manager)->patchJson("/api/store/coupons/{$otherCoupon->getKey()}", [
            'name' => '越权修改',
        ])->assertNotFound()->assertJsonPath('code', 40400);
        $this->assertNotSame('越权修改', $otherCoupon->fresh()->name);
        [, $cashier] = $this->makeStaff(StoreRole::Cashier, $store);
        $this->apiActingAs($cashier)->getJson('/api/store/coupons?store_id='.$store->getKey())
            ->assertForbidden()
            ->assertJsonPath('code', 40300);
    }

    public function test_coupon_date_range_and_request_validation(): void
    {
        [$store, $manager] = $this->makeStaff(StoreRole::Owner);

        $this->apiActingAs($manager)->postJson('/api/store/coupons', [
            'store_id' => $store->getKey(),
            'name' => '错误日期券',
            'amount' => 500,
            'starts_at' => '2026-12-31 00:00:00',
            'ends_at' => '2026-12-16 00:00:00',
        ])->assertStatus(400)->assertJsonPath('code', 40000);
        $this->apiActingAs($manager)->postJson('/api/store/coupons', [
            'store_id' => $store->getKey(),
            'name' => '零金额券',
            'amount' => 0,
        ])->assertStatus(422)->assertJsonStructure(['data' => ['errors' => ['amount']]]);
        $this->assertDatabaseCount('coupons', 0);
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
