<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Enums\StorePermission;
use App\Enums\StoreRole;
use App\Models\Store;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AdminAuthControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_staff_can_login_and_read_current_memberships(): void
    {
        $store = Store::factory()->create(['name' => '好食光总店']);
        $staff = User::factory()->create([
            'name' => '值班店长',
            'email' => 'manager@example.test',
            'password' => 'secret-pass',
        ]);
        StoreUser::factory()->for($store)->for($staff)->create(['role' => StoreRole::Manager]);

        $response = $this->postJson('/api/admin/auth/login', [
            'email' => 'MANAGER@example.test ',
            'password' => 'secret-pass',
        ]);

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.email', 'manager@example.test')
            ->assertJsonPath('data.memberships.0.store_id', $store->getKey())
            ->assertJsonPath('data.memberships.0.store_name', '好食光总店')
            ->assertJsonPath('data.memberships.0.role', StoreRole::Manager->value)
            ->assertJsonStructure([
                'data' => [
                    'access_token',
                    'refresh_token',
                    'expires_in',
                    'user' => ['id', 'name', 'email'],
                    'memberships' => [['store_id', 'store_name', 'role', 'role_label', 'permissions']],
                ],
            ]);
        $permissions = $response->json('data.memberships.0.permissions');
        $this->assertContains(StorePermission::OrdersAccept->value, $permissions);
        $this->assertContains(StorePermission::MenuManage->value, $permissions);
        $this->assertNotContains(StorePermission::StaffManage->value, $permissions);

        $this->withToken($response->json('data.access_token'))
            ->getJson('/api/admin/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.id', $staff->getKey())
            ->assertJsonPath('data.memberships.0.role', StoreRole::Manager->value);
    }

    public function test_login_rejects_wrong_password_or_unknown_email_with_40110(): void
    {
        User::factory()->create(['email' => 'staff@example.test', 'password' => 'secret-pass']);

        foreach ([
            ['email' => 'staff@example.test', 'password' => 'wrong-pass'],
            ['email' => 'nobody@example.test', 'password' => 'secret-pass'],
        ] as $credentials) {
            $this->postJson('/api/admin/auth/login', $credentials)
                ->assertUnauthorized()
                ->assertJsonPath('code', 40110)
                ->assertJsonPath('message', '邮箱或密码错误');
        }
    }

    public function test_customer_without_store_membership_cannot_login_to_admin(): void
    {
        User::factory()->create(['email' => 'customer@example.test', 'password' => 'secret-pass']);

        $this->postJson('/api/admin/auth/login', [
            'email' => 'customer@example.test',
            'password' => 'secret-pass',
        ])
            ->assertForbidden()
            ->assertJsonPath('code', 40300)
            ->assertJsonPath('message', '当前账号没有可用门店权限');
    }

    public function test_staff_create_command_creates_working_admin_account_without_printing_password(): void
    {
        $store = Store::factory()->create(['name' => '新门店']);

        $this->artisan('savor:staff', [
            'email' => 'owner@example.test',
            '--name' => '店主',
            '--password' => 'strong-pass-001',
            '--store' => (string) $store->getKey(),
            '--role' => StoreRole::Owner->value,
        ])
            ->doesntExpectOutputToContain('strong-pass-001')
            ->assertSuccessful();

        $this->assertDatabaseHas('users', [
            'email' => 'owner@example.test',
            'name' => '店主',
        ]);
        $user = User::query()->where('email', 'owner@example.test')->firstOrFail();
        $this->assertDatabaseHas('store_users', [
            'store_id' => $store->getKey(),
            'user_id' => $user->getKey(),
            'role' => StoreRole::Owner->value,
            'status' => 1,
        ]);

        $this->postJson('/api/admin/auth/login', [
            'email' => 'owner@example.test',
            'password' => 'strong-pass-001',
        ])
            ->assertOk()
            ->assertJsonPath('data.memberships.0.role', StoreRole::Owner->value);
    }
}
