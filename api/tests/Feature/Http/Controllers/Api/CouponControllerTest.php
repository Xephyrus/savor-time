<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\CouponType;
use App\Models\Coupon;
use App\Models\Store;
use App\Models\User;
use App\Models\UserCoupon;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class CouponControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_customers_can_browse_available_coupons_and_claim_until_limit_or_stock_runs_out(): void
    {
        $store = Store::factory()->create();
        $coupon = Coupon::factory()->for($store)->create([
            'name' => '新客立减券',
            'amount' => 500,
            'min_order_amount' => 2000,
            'total_quantity' => 2,
            'per_user_limit' => 1,
        ]);
        $expired = Coupon::factory()->for($store)->create([
            'starts_at' => now()->subDays(5),
            'ends_at' => now()->subDay(),
        ]);
        Coupon::factory()->for($store)->create(['status' => 0]);

        $this->getJson('/api/coupons?store_id='.$store->getKey())
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $coupon->getKey())
            ->assertJsonPath('data.items.0.amount', 500)
            ->assertJsonPath('data.items.0.type', CouponType::Fixed->value)
            ->assertJsonPath('data.items.0.remaining_count', 2);

        $first = User::factory()->create();
        $second = User::factory()->create();
        $third = User::factory()->create();

        $this->apiActingAs($first)->postJson("/api/coupons/{$coupon->getKey()}/claim")
            ->assertCreated()
            ->assertJsonPath('data.coupon_id', $coupon->getKey())
            ->assertJsonPath('data.status', UserCoupon::STATUS_UNUSED)
            ->assertJsonPath('data.usable_now', true)
            ->assertJsonPath('data.coupon.name', '新客立减券');
        $this->assertDatabaseHas('user_coupons', [
            'coupon_id' => $coupon->getKey(),
            'user_id' => $first->getKey(),
            'status' => UserCoupon::STATUS_UNUSED,
        ]);
        $this->apiActingAs($first)->postJson("/api/coupons/{$coupon->getKey()}/claim")
            ->assertStatus(422)
            ->assertJsonPath('code', 42233);
        $this->apiActingAs($second)->postJson("/api/coupons/{$coupon->getKey()}/claim")->assertCreated();
        $this->apiActingAs($third)->postJson("/api/coupons/{$coupon->getKey()}/claim")
            ->assertStatus(422)
            ->assertJsonPath('code', 42232);
        $this->getJson('/api/coupons?store_id='.$store->getKey())
            ->assertJsonPath('data.items.0.remaining_count', 0);

        $this->apiActingAs($third)->postJson("/api/coupons/{$expired->getKey()}/claim")
            ->assertStatus(422)
            ->assertJsonPath('code', 42230);
        $this->assertDatabaseCount('user_coupons', 2);
    }

    public function test_my_coupons_requires_login_and_filters_by_current_user_and_status(): void
    {
        $store = Store::factory()->create();
        $unusedCoupon = Coupon::factory()->for($store)->create(['name' => '待使用券']);
        $usedCoupon = Coupon::factory()->for($store)->create(['name' => '已使用券']);
        $user = User::factory()->create();
        $other = User::factory()->create();
        $unused = UserCoupon::factory()->create([
            'coupon_id' => $unusedCoupon->getKey(),
            'store_id' => $store->getKey(),
            'user_id' => $user->getKey(),
            'status' => UserCoupon::STATUS_UNUSED,
        ]);
        UserCoupon::factory()->create([
            'coupon_id' => $usedCoupon->getKey(),
            'store_id' => $store->getKey(),
            'user_id' => $user->getKey(),
            'status' => UserCoupon::STATUS_USED,
            'order_id' => 999,
            'used_at' => now(),
        ]);
        UserCoupon::factory()->create([
            'coupon_id' => $unusedCoupon->getKey(),
            'store_id' => $store->getKey(),
            'user_id' => $other->getKey(),
        ]);

        $this->getJson('/api/coupons/my?store_id='.$store->getKey())->assertUnauthorized();
        $this->apiActingAs($user)->getJson('/api/coupons/my?store_id='.$store->getKey())
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $unused->getKey())
            ->assertJsonPath('data.items.0.status', UserCoupon::STATUS_UNUSED)
            ->assertJsonPath('data.items.0.coupon.name', '待使用券');
        $this->apiActingAs($user)->getJson('/api/coupons/my?store_id='.$store->getKey().'&status=all')
            ->assertOk()
            ->assertJsonCount(2, 'data.items');
        $this->apiActingAs($user)->getJson('/api/coupons/my?store_id='.$store->getKey().'&status=used')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.status', UserCoupon::STATUS_USED)
            ->assertJsonPath('data.items.0.order_id', 999)
            ->assertJsonPath('data.items.0.coupon.name', '已使用券');
    }
}
