<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\StoreRole;
use App\Models\Store;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The admin seed user can only be created outside production.');
        }

        $email = strtolower(trim((string) config('savor.admin_seed.email')));
        $name = trim((string) config('savor.admin_seed.name'));
        $password = (string) config('savor.admin_seed.password');
        $storeId = (int) config('savor.admin_seed.store_id');

        if (
            ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 255
            || $name === ''
            || strlen($password) < 8
            || $storeId < 1
        ) {
            throw new RuntimeException('Configure a valid admin seed email, name, password (at least 8 characters), and positive store ID.');
        }

        DB::transaction(function () use ($email, $name, $password, $storeId): void {
            $store = Store::query()->find($storeId);

            if (! $store instanceof Store) {
                $store = new Store;
                $store->forceFill([
                    'id' => $storeId,
                    'tenant_id' => 0,
                    'name' => 'SavorTime 示例门店',
                    'status' => 1,
                    'pay_mode' => 1,
                ])->save();
            }

            $user = User::query()->updateOrCreate(
                ['email' => $email],
                ['name' => $name, 'password' => $password],
            );

            StoreUser::query()->updateOrCreate(
                ['store_id' => $storeId, 'user_id' => $user->getKey()],
                ['role' => StoreRole::Owner, 'status' => 1],
            );
        });

        $this->command?->info("Admin seed user ready: {$email} (store={$storeId}, role=owner)");
    }
}
