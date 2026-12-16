<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\ErrorCode;
use App\Enums\StorePermission;
use App\Enums\StoreRole;
use App\Exceptions\BizException;
use App\Models\StoreUser;
use App\Models\User;
use App\Support\Type;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class StaffService
{
    public function __construct(private readonly StoreAccessService $access) {}

    /**
     * @return array<string, mixed>
     */
    public function list(User $user, int $storeId): array
    {
        $this->access->authorize($user, $storeId, StorePermission::StaffManage);

        /** @var Collection<int, StoreUser> $memberships */
        $memberships = StoreUser::query()
            ->where('store_id', $storeId)
            ->with('user')
            ->orderBy('id')
            ->get();

        return [
            'items' => $memberships
                ->map(fn (mixed $membership): array => $this->present(Type::as($membership, StoreUser::class), $user))
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function create(User $user, array $data): array
    {
        $storeId = (int) $data['store_id'];
        $this->access->authorize($user, $storeId, StorePermission::StaffManage);

        if (User::query()->where('email', $data['email'])->exists()) {
            throw ValidationException::withMessages([
                'email' => ['该邮箱已存在，请更换邮箱'],
            ]);
        }

        $membership = DB::transaction(function () use ($data, $storeId): StoreUser {
            $newUser = User::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);

            return StoreUser::query()->create([
                'store_id' => $storeId,
                'user_id' => $newUser->getKey(),
                'role' => StoreRole::from($data['role']),
                'status' => 1,
            ]);
        });

        return $this->present($membership->load('user'), $user);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function update(User $user, StoreUser $membership, array $data): array
    {
        $this->access->authorize($user, $membership->store_id, StorePermission::StaffManage);
        $nextRole = isset($data['role']) ? StoreRole::from($data['role']) : $membership->role;
        $nextStatus = isset($data['status']) ? (int) $data['status'] : $membership->status;
        $this->guardLastActiveOwner(
            $membership,
            $nextRole === StoreRole::Owner && $nextStatus === 1,
        );
        $membership->role = $nextRole;
        $membership->status = $nextStatus;
        $membership->save();

        return $this->present($membership->load('user'), $user);
    }

    public function delete(User $user, StoreUser $membership): void
    {
        $this->access->authorize($user, $membership->store_id, StorePermission::StaffManage);
        $this->guardLastActiveOwner($membership, false);
        $membership->delete();
    }

    private function guardLastActiveOwner(StoreUser $membership, bool $willRemainActiveOwner): void
    {
        if (
            $willRemainActiveOwner
            || $membership->role !== StoreRole::Owner
            || $membership->status !== 1
        ) {
            return;
        }

        $hasOtherOwner = StoreUser::query()
            ->where('store_id', $membership->store_id)
            ->whereKeyNot($membership->getKey())
            ->where('role', StoreRole::Owner->value)
            ->where('status', 1)
            ->exists();

        if (! $hasOtherOwner) {
            throw new BizException(ErrorCode::LastOwnerRequired);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function present(StoreUser $membership, User $actor): array
    {
        $membership->loadMissing('user');

        return [
            'id' => $membership->getKey(),
            'user_id' => $membership->user_id,
            'name' => $membership->user?->name,
            'email' => $membership->user?->email,
            'role' => $membership->role->value,
            'role_label' => $membership->role->label(),
            'status' => $membership->status,
            'is_self' => $membership->user_id === $actor->getKey(),
            'permissions' => $membership->role->permissionValues(),
        ];
    }
}
