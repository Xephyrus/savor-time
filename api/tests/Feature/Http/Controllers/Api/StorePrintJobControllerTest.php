<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\StoreRole;
use App\Models\Order;
use App\Models\PrintJob;
use App\Models\Store;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class StorePrintJobControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_staff_can_list_print_jobs_scoped_to_store_with_filters(): void
    {
        [$store, $manager] = $this->makeStaff(StoreRole::Manager);
        $order = Order::factory()->for($store)->for(User::factory())->create();
        $kitchen = $this->makeJob($store, $order, PrintJob::TYPE_KITCHEN, PrintJob::STATUS_SUCCESS);
        $front = $this->makeJob($store, $order, PrintJob::TYPE_FRONT, PrintJob::STATUS_FAILED, 5, 'printer offline');
        $otherStore = Store::factory()->create();
        $otherOrder = Order::factory()->for($otherStore)->for(User::factory())->create();
        $this->makeJob($otherStore, $otherOrder, PrintJob::TYPE_KITCHEN, PrintJob::STATUS_FAILED);

        $this->apiActingAs($manager)->getJson('/api/store/print-jobs?store_id='.$store->getKey())
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonFragment([
                'id' => $kitchen->getKey(),
                'order_no' => $order->order_no,
                'job_type_label' => '后厨单',
                'status_label' => '打印成功',
            ]);
        $this->apiActingAs($manager)->getJson('/api/store/print-jobs?status=2')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $front->getKey())
            ->assertJsonPath('data.items.0.job_type_label', '前台小票')
            ->assertJsonPath('data.items.0.last_error', 'printer offline')
            ->assertJsonPath('data.items.0.retry_count', 5);
        $this->apiActingAs($manager)->getJson('/api/store/print-jobs?job_type=1')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $kitchen->getKey());
        $this->apiActingAs($manager)->getJson('/api/store/print-jobs?store_id='.$otherStore->getKey())
            ->assertNotFound()
            ->assertJsonPath('code', 40400);

        $customer = User::factory()->create();
        $this->apiActingAs($customer)->getJson('/api/store/print-jobs')
            ->assertForbidden()
            ->assertJsonPath('code', 40300);
    }

    public function test_staff_can_retry_failed_print_job_and_foreign_job_is_hidden(): void
    {
        [$store, $kitchenStaff] = $this->makeStaff(StoreRole::Kitchen);
        $order = Order::factory()->for($store)->for(User::factory())->create();
        $job = $this->makeJob($store, $order, PrintJob::TYPE_KITCHEN, PrintJob::STATUS_FAILED, 5, 'printer offline');
        $otherStore = Store::factory()->create();
        $otherOrder = Order::factory()->for($otherStore)->for(User::factory())->create();
        $otherJob = $this->makeJob($otherStore, $otherOrder, PrintJob::TYPE_KITCHEN, PrintJob::STATUS_FAILED);

        $this->apiActingAs($kitchenStaff)->postJson("/api/store/print-jobs/{$job->getKey()}/retry")
            ->assertOk()
            ->assertJsonPath('data.status', PrintJob::STATUS_PENDING)
            ->assertJsonPath('data.status_label', '待打印')
            ->assertJsonPath('data.retry_count', 0)
            ->assertJsonPath('data.last_error', null)
            ->assertJsonPath('data.next_retry_at', null);
        $this->assertDatabaseHas('print_jobs', [
            'id' => $job->getKey(),
            'status' => PrintJob::STATUS_PENDING,
            'retry_count' => 0,
            'last_error' => null,
        ]);
        $this->apiActingAs($kitchenStaff)->postJson("/api/store/print-jobs/{$otherJob->getKey()}/retry")
            ->assertNotFound()
            ->assertJsonPath('code', 40400);
        $this->assertSame(PrintJob::STATUS_FAILED, $otherJob->fresh()->status);
    }

    private function makeJob(
        Store $store,
        Order $order,
        int $type,
        int $status,
        int $retryCount = 0,
        ?string $lastError = null,
    ): PrintJob {
        return PrintJob::factory()->create([
            'store_id' => $store->getKey(),
            'order_id' => $order->getKey(),
            'job_type' => $type,
            'status' => $status,
            'retry_count' => $retryCount,
            'last_error' => $lastError,
            'next_retry_at' => $status === PrintJob::STATUS_FAILED ? null : now()->addMinute(),
        ]);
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
