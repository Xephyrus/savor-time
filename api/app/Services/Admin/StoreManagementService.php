<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\ErrorCode;
use App\Enums\StorePermission;
use App\Enums\StoreRole;
use App\Exceptions\BizException;
use App\Models\Store;
use App\Models\StoreUser;
use App\Models\User;
use App\Services\Catalog\MenuService;
use Illuminate\Support\Facades\DB;

final class StoreManagementService
{
    public function __construct(
        private readonly StoreAccessService $access,
        private readonly MenuService $menu,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function create(User $user, array $data): array
    {
        if ($this->access->accessibleStoreIds($user, StorePermission::StaffManage) === []) {
            throw new BizException(ErrorCode::Forbidden, '仅门店所有者可以创建新门店');
        }

        $store = DB::transaction(function () use ($user, $data): Store {
            $store = Store::query()->create([
                'tenant_id' => 0,
                'name' => $data['name'],
                'contact_phone' => $data['contact_phone'] ?? null,
                'address' => $data['address'] ?? null,
                'business_hours' => $this->businessHours($data),
                'status' => 1,
                'pay_mode' => 1,
            ]);
            StoreUser::query()->create([
                'store_id' => $store->getKey(),
                'user_id' => $user->getKey(),
                'role' => StoreRole::Owner,
                'status' => 1,
            ]);

            return $store;
        });

        return [
            'store' => $this->presentStore($store),
            'role' => StoreRole::Owner->value,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function show(User $user, int $storeId): array
    {
        $this->access->authorize($user, $storeId, StorePermission::StaffManage);
        $store = Store::query()->find($storeId);

        if (! $store instanceof Store) {
            throw new BizException(ErrorCode::StoreUnavailable);
        }

        return $this->presentStore($store);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function update(User $user, int $storeId, array $data): array
    {
        $this->access->authorize($user, $storeId, StorePermission::StaffManage);
        $store = Store::query()->find($storeId);

        if (! $store instanceof Store) {
            throw new BizException(ErrorCode::StoreUnavailable);
        }

        $store->fill([
            'name' => $data['name'] ?? $store->name,
            'contact_phone' => array_key_exists('contact_phone', $data) ? $data['contact_phone'] : $store->contact_phone,
            'address' => array_key_exists('address', $data) ? $data['address'] : $store->address,
            'banner_url' => array_key_exists('banner_url', $data) ? $data['banner_url'] : $store->banner_url,
        ]);

        if (
            array_key_exists('business_hours_open', $data)
            || array_key_exists('business_hours_close', $data)
        ) {
            $store->business_hours = $this->businessHours($data);
        }

        $store->save();
        $this->menu->forget((int) $store->getKey());

        return $this->presentStore($store);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{open: string, close: string}|null
     */
    private function businessHours(array $data): ?array
    {
        $open = $data['business_hours_open'] ?? null;
        $close = $data['business_hours_close'] ?? null;

        if (! is_string($open) || $open === '' || ! is_string($close) || $close === '') {
            return null;
        }

        return ['open' => $open, 'close' => $close];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentStore(Store $store): array
    {
        $hours = is_array($store->business_hours) ? $store->business_hours : null;
        $open = is_string($hours['open'] ?? null) ? $hours['open'] : null;
        $close = is_string($hours['close'] ?? null) ? $hours['close'] : null;

        return [
            'id' => $store->getKey(),
            'name' => $store->name,
            'contact_phone' => $store->contact_phone,
            'address' => $store->address,
            'banner_url' => $store->banner_url,
            'business_hours_open' => $open,
            'business_hours_close' => $close,
            'business_hours' => $open !== null && $close !== null ? "{$open} - {$close}" : null,
            'status' => $store->status,
        ];
    }
}
