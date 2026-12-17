<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Enums\StoreRole;
use App\Models\Store;
use App\Models\StoreUser;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class AdminUserSeederTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_seed_user_can_log_in_and_seeding_twice_does_not_duplicate_accounts(): void
    {
        config()->set('savor.admin_seed', [
            'email' => 'admin@example.test',
            'name' => '管理后台管理员',
            'password' => 'strong-admin-pass',
            'store_id' => 1,
        ]);

        $this->seed(AdminUserSeeder::class);
        $this->seed(AdminUserSeeder::class);

        $store = Store::query()->findOrFail(1);
        $this->assertSame('SavorTime 示例门店', $store->name);
        $this->assertSame(1, User::query()->where('email', 'admin@example.test')->count());
        $this->assertSame(1, StoreUser::query()->where('store_id', $store->getKey())->count());

        $this->postJson('/api/admin/auth/login', [
            'email' => 'admin@example.test',
            'password' => 'strong-admin-pass',
        ])
            ->assertOk()
            ->assertJsonPath('data.memberships.0.role', StoreRole::Owner->value);
    }

    public function test_seed_user_requires_a_password(): void
    {
        config()->set('savor.admin_seed', [
            'email' => 'admin@example.test',
            'name' => '管理后台管理员',
            'password' => '',
            'store_id' => 1,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Configure a valid admin seed email');

        $this->seed(AdminUserSeeder::class);
    }
}
