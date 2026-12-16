<?php

declare(strict_types=1);

namespace App\Enums;

enum StoreRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Cashier = 'cashier';
    case Kitchen = 'kitchen';

    public function label(): string
    {
        return match ($this) {
            self::Owner => '门店所有者',
            self::Manager => '店长',
            self::Cashier => '收银 / 前台',
            self::Kitchen => '后厨',
        };
    }

    /**
     * @return list<StorePermission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => StorePermission::cases(),
            self::Manager => array_values(array_filter(
                StorePermission::cases(),
                static fn (StorePermission $permission): bool => $permission !== StorePermission::StaffManage,
            )),
            self::Cashier => [
                StorePermission::OrdersView,
                StorePermission::OrdersAccept,
                StorePermission::OrdersReady,
                StorePermission::OrdersComplete,
                StorePermission::TablesManage,
                StorePermission::TablesClean,
            ],
            self::Kitchen => [
                StorePermission::OrdersView,
                StorePermission::OrdersReady,
            ],
        };
    }

    public function hasPermission(StorePermission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /**
     * @return list<string>
     */
    public function permissionValues(): array
    {
        return array_map(
            static fn (StorePermission $permission): string => $permission->value,
            $this->permissions(),
        );
    }
}
