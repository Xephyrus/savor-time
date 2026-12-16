<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderReview;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class OrderReviewControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_customer_can_review_completed_order_once_and_read_it_back(): void
    {
        $this->travelTo('2026-12-16 13:00:00');
        $user = User::factory()->create();
        $other = User::factory()->create();
        $store = Store::factory()->create();
        $order = $this->makeOrder($store, $user, OrderStatus::Completed);

        $this->postJson("/api/orders/{$order->order_no}/review", ['rating' => 5])->assertUnauthorized();
        $this->apiActingAs($other)->postJson("/api/orders/{$order->order_no}/review", ['rating' => 5])
            ->assertNotFound()
            ->assertJsonPath('code', 40400);
        $this->apiActingAs($user)->postJson("/api/orders/{$order->order_no}/review", ['rating' => 0])
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['errors' => ['rating']]]);

        $this->apiActingAs($user)->postJson("/api/orders/{$order->order_no}/review", [
            'rating' => 5,
            'content' => '  牛肉饭很香，出餐速度也快。  ',
            'images' => ['https://img.example.test/review-1.jpg'],
        ])->assertCreated()
            ->assertJsonPath('data.rating', 5)
            ->assertJsonPath('data.content', '牛肉饭很香，出餐速度也快。')
            ->assertJsonCount(1, 'data.images')
            ->assertJsonPath('data.reply', null);
        $this->assertDatabaseHas('order_reviews', [
            'store_id' => $store->getKey(),
            'user_id' => $user->getKey(),
            'order_id' => $order->getKey(),
            'rating' => 5,
            'content' => '牛肉饭很香，出餐速度也快。',
        ]);
        $this->assertSame(1, OrderReview::query()->count());

        $this->apiActingAs($user)->postJson("/api/orders/{$order->order_no}/review", [
            'rating' => 4,
        ])->assertStatus(400)->assertJsonPath('code', 40000);
        $this->assertSame(1, OrderReview::query()->count());

        $this->apiActingAs($user)->getJson("/api/orders/{$order->order_no}/review")
            ->assertOk()
            ->assertJsonPath('data.rating', 5)
            ->assertJsonPath('data.content', '牛肉饭很香，出餐速度也快。')
            ->assertJsonCount(1, 'data.images');
        $this->apiActingAs($other)->getJson("/api/orders/{$order->order_no}/review")
            ->assertNotFound();
    }

    public function test_unfinished_or_unreviewed_order_handling(): void
    {
        $user = User::factory()->create();
        $store = Store::factory()->create();
        $paidOrder = $this->makeOrder($store, $user, OrderStatus::Paid);

        $this->apiActingAs($user)->postJson("/api/orders/{$paidOrder->order_no}/review", [
            'rating' => 4,
        ])->assertStatus(400)->assertJsonPath('code', 40000);
        $this->assertDatabaseCount('order_reviews', 0);
        $this->apiActingAs($user)->getJson("/api/orders/{$paidOrder->order_no}/review")
            ->assertOk()
            ->assertJsonPath('data', null);
        $this->apiActingAs($user)->getJson('/api/orders/NOT-EXISTENT/review')
            ->assertNotFound()
            ->assertJsonPath('code', 40400);
    }

    private function makeOrder(Store $store, User $user, OrderStatus $status): Order
    {
        return Order::factory()->for($store)->for($user)->create([
            'status' => $status,
            'total_amount' => 3600,
            'pay_amount' => 3600,
            'paid_amount' => $status === OrderStatus::Completed ? 3600 : 3600,
        ]);
    }
}
