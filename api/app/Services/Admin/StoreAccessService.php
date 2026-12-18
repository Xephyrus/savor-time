<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\ErrorCode;
use App\Enums\StorePermission;
use App\Exceptions\BizException;
use App\Models\StoreUser;
use App\Models\User;
use App\Support\Type;
use Illuminate\Support\Collection;

final class StoreAccessService
{
    /**
     * @return Collection<int, StoreUser>
     */
    public function memberships(User $user): Collection
    {
        return StoreUser::query()
            ->where('user_id', $user->getKey())
            ->where('status', 1)
            ->whereHas('store', static function ($query): void {
                $query->where('status', 1);
            })
            ->with('store')
            ->orderBy('store_id')
            ->get();
    }

    public function authorize(User $user, int $storeId, StorePermission $permission): StoreUser
    {
        return $this->authorizeAny($user, $storeId, $permission);
    }

    public function authorizeAny(User $user, int $storeId, StorePermission ...$permissions): StoreUser
    {
        $membership = StoreUser::query()
            ->where('user_id', $user->getKey())
            ->where('store_id', $storeId)
            ->where('status', 1)
            ->whereHas('store', static function ($query): void {
                $query->where('status', 1);
            })
            ->first();

        if (! $membership instanceof StoreUser) {
            throw new BizException(ErrorCode::NotFound);
        }

        foreach ($permissions as $permission) {
            if ($membership->role->hasPermission($permission)) {
                return $membership;
            }
        }

        throw new BizException(ErrorCode::Forbidden);
    }

    /**
     * @return list<int>
     */
    public function accessibleStoreIds(User $user, StorePermission $permission): array
    {
        return $this->memberships($user)
            ->filter(static fn (StoreUser $membership): bool => $membership->role->hasPermission($permission))
            ->pluck('store_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * @return list<int>
     */
    public function requireAnyStore(User $user, StorePermission $permission): array
    {
        $storeIds = $this->accessibleStoreIds($user, $permission);

        if ($storeIds === []) {
            throw new BizException(ErrorCode::Forbidden);
        }

        return $storeIds;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function presentMemberships(User $user): array
    {
        return $this->memberships($user)
            ->map(static function (mixed $membership): array {
                $membership = Type::as($membership, StoreUser::class);

                return [
                    'store_id' => $membership->store_id,
                    'store_name' => $membership->store?->name,
                    'role' => $membership->role->value,
                    'role_label' => $membership->role->label(),
                    'permissions' => $membership->role->permissionValues(),
                ];
            })
            ->values()
            ->all();
    }
}
