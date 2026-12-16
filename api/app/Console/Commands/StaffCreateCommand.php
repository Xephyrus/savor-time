<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\StoreRole;
use App\Models\Store;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('savor:staff {email} {--name=} {--password=} {--store=1} {--role=manager}')]
#[Description('Create or update a store staff account and membership')]
class StaffCreateCommand extends Command
{
    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $storeId = (int) $this->option('store');
        $store = Store::query()->find($storeId);
        $role = StoreRole::tryFrom((string) $this->option('role'));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Invalid email address.');

            return self::FAILURE;
        }

        if (! $store instanceof Store) {
            $this->error("Store [{$storeId}] does not exist.");

            return self::FAILURE;
        }

        if (! $role instanceof StoreRole) {
            $this->error('Role must be one of: '.implode(', ', array_map(static fn (StoreRole $item): string => $item->value, StoreRole::cases())));

            return self::FAILURE;
        }

        $password = (string) ($this->option('password') ?: $this->secret('Password (minimum 8 characters)'));

        if (strlen($password) < 8) {
            $this->error('Password must contain at least 8 characters.');

            return self::FAILURE;
        }

        $name = (string) ($this->option('name') ?: strstr($email, '@', true));

        DB::transaction(function () use ($email, $name, $password, $store, $role): void {
            $user = User::query()->where('email', $email)->first();

            if (! $user instanceof User) {
                $user = User::query()->create([
                    'name' => $name,
                    'email' => $email,
                    'password' => $password,
                ]);
            } else {
                if ($this->option('name') !== null) {
                    $user->name = $name;
                }

                if ($this->option('password') !== null) {
                    $user->password = $password;
                }

                $user->save();
            }

            StoreUser::query()->updateOrCreate(
                ['store_id' => $store->getKey(), 'user_id' => $user->getKey()],
                ['role' => $role, 'status' => 1],
            );
        });

        $this->info("Staff account ready: {$email} store={$store->name} role={$role->value}");

        return self::SUCCESS;
    }
}
