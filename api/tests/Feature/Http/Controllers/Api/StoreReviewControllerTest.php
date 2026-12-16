<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Enums\StoreRole;
use App\Models\Order;
use App\Models\OrderReview;
use App\Models\Store;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class StoreReviewControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_staff_can_list_filter_reviews_with_average_and_customer_identity(): void
    {
        [$store, $owner] = $this->makeStaff(StoreRole::Owner);
        $customerA = User::factory()->create(['nickname' => '小满']);
        $customerB = User::factory()->create(['nickname' => '阿青']);
        $orderA = $this->makeCompletedOrder($store, $customerA);
        $orderB = $this->makeCompletedOrder($store, $customerB);
        $older = OrderReview::factory()->create([
            'store_id' => $store->getKey(),
            'user_id' => $customerA->getKey(),
            'order_id' => $orderA->getKey(),
            'rating' => 5,
            'content' => '很好吃',
        ]);
        $newer = OrderReview::factory()->create([
            'store_id' => $store->getKey(),
            'user_id' => $customerB->getKey(),
            'order_id' => $orderB->getKey(),
            'rating' => 3,
            'content' => '出餐稍慢',
        ]);

        $this->getJson('/api/store/reviews?store_id='.$store->getKey())->assertUnauthorized();
        $this->apiActingAs($owner)->getJson('/api/store/reviews?store_id='.$store->getKey().'&per_page=1')
            ->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.page', 1)
            ->assertJsonPath('data.per_page', 1)
            ->assertJsonPath('data.average_rating', 4)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $newer->getKey())
            ->assertJsonPath('data.items.0.order_no', $orderB->order_no)
            ->assertJsonPath('data.items.0.user.nickname', '阿青')
            ->assertJsonPath('data.items.0.user.id', $customerB->getKey());
        $this->apiActingAs($owner)->getJson('/api/store/reviews?store_id='.$store->getKey().'&rating=5')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $older->getKey())
            ->assertJsonPath('data.items.0.content', '很好吃');
        $this->apiActingAs($owner)->getJson('/api/store/reviews?store_id='.$store->getKey().'&rating=6')
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['errors' => ['rating']]]);
    }

    public function test_owner_can_reply_and_customer_sees_reply_but_cross_store_is_rejected(): void
    {
        [$store, $owner] = $this->makeStaff(StoreRole::Owner);
        $customer = User::factory()->create();
        $order = $this->makeCompletedOrder($store, $customer);
        $review = OrderReview::factory()->create([
            'store_id' => $store->getKey(),
            'user_id' => $customer->getKey(),
            'order_id' => $order->getKey(),
            'rating' => 4,
        ]);
        $otherStore = Store::factory()->create();
        $otherOwner = User::factory()->create();
        StoreUser::factory()->for($otherStore)->for($otherOwner)->create(['role' => StoreRole::Owner]);

        $this->apiActingAs($owner)->postJson("/api/store/reviews/{$review->getKey()}/reply", [
            'reply' => '  感谢反馈，我们会继续努力。  ',
        ])->assertOk()
            ->assertJsonPath('data.reply', '感谢反馈，我们会继续努力。')
            ->assertJsonPath('data.user.id', $customer->getKey());
        $this->assertNotNull($review->fresh()->replied_at);
        $this->assertSame('感谢反馈，我们会继续努力。', $review->fresh()->reply);

        $this->apiActingAs($otherOwner)->postJson("/api/store/reviews/{$review->getKey()}/reply", [
            'reply' => '越权回复',
        ])->assertNotFound()->assertJsonPath('code', 40400);
        $this->assertSame('感谢反馈，我们会继续努力。', $review->fresh()->reply);
        $this->apiActingAs($customer)->getJson("/api/orders/{$order->order_no}/review")
            ->assertOk()
            ->assertJsonPath('data.reply', '感谢反馈，我们会继续努力。');
        $this->apiActingAs($owner)->postJson("/api/store/reviews/{$review->getKey()}/reply", [
            'reply' => '',
        ])->assertStatus(422)->assertJsonStructure(['data' => ['errors' => ['reply']]]);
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

    private function makeCompletedOrder(Store $store, User $user): Order
    {
        return Order::factory()->for($store)->for($user)->create([
            'status' => OrderStatus::Completed,
            'total_amount' => 3600,
            'pay_amount' => 3600,
            'paid_amount' => 3600,
        ]);
    }
}
