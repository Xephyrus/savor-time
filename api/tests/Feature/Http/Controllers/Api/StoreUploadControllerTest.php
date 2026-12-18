<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\StoreRole;
use App\Models\Store;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StoreUploadControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guest_cannot_upload_store_image(): void
    {
        $store = Store::factory()->create();

        $this->post('/api/store/uploads', [
            'store_id' => $store->getKey(),
            'purpose' => 'dish',
            'file' => UploadedFile::fake()->image('dish.jpg', 200, 200),
        ])->assertUnauthorized();
    }

    public function test_kitchen_staff_cannot_upload_store_image(): void
    {
        [$store, $kitchen] = $this->makeStaff(StoreRole::Kitchen);

        $this->apiActingAs($kitchen)->post('/api/store/uploads', [
            'store_id' => $store->getKey(),
            'purpose' => 'dish',
            'file' => UploadedFile::fake()->image('dish.jpg', 200, 200),
        ])->assertForbidden()
            ->assertJsonPath('code', 40300);
    }

    public function test_upload_rejects_non_image_and_oversized_files(): void
    {
        Storage::fake('public');
        [$store, $manager] = $this->makeStaff(StoreRole::Manager);

        $this->apiActingAs($manager)->post('/api/store/uploads', [
            'store_id' => $store->getKey(),
            'purpose' => 'dish',
            'file' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
        ])->assertUnprocessable();

        $this->apiActingAs($manager)->post('/api/store/uploads', [
            'store_id' => $store->getKey(),
            'purpose' => 'banner',
            'file' => UploadedFile::fake()->image('huge.jpg')->size(3072),
        ])->assertUnprocessable();
    }

    public function test_manager_can_upload_image_and_receive_absolute_url(): void
    {
        Storage::fake('public');
        [$store, $manager] = $this->makeStaff(StoreRole::Manager);

        $response = $this->apiActingAs($manager)->post('/api/store/uploads', [
            'store_id' => $store->getKey(),
            'purpose' => 'dish',
            'file' => UploadedFile::fake()->image('cover.png', 320, 240),
        ])->assertCreated()
            ->assertJsonPath('data.purpose', 'dish');

        $url = (string) $response->json('data.url');
        $path = (string) $response->json('data.path');

        $this->assertNotSame('', $url);
        $this->assertStringStartsWith(rtrim((string) config('app.url'), '/').'/storage/', $url);
        $this->assertStringContainsString('uploads/'.$store->getKey().'/dish/', $path);
        Storage::disk('public')->assertExists($path);
    }

    /**
     * @return array{0: Store, 1: User}
     */
    private function makeStaff(StoreRole $role, ?Store $store = null): array
    {
        $store ??= Store::factory()->create(['name' => '好食光总店']);
        $user = User::factory()->create();
        StoreUser::factory()->for($store)->for($user)->create(['role' => $role]);

        return [$store, $user];
    }
}
