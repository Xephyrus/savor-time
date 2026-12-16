<?php

declare(strict_types=1);

namespace Tests\Unit\Enums;

use App\Enums\StorePermission;
use App\Enums\StoreRole;
use PHPUnit\Framework\TestCase;

class StoreRoleTest extends TestCase
{
    public function test_owner_has_every_store_permission(): void
    {
        foreach (StorePermission::cases() as $permission) {
            $this->assertTrue(StoreRole::Owner->hasPermission($permission));
        }
    }

    public function test_manager_can_operate_store_but_cannot_manage_staff(): void
    {
        $this->assertTrue(StoreRole::Manager->hasPermission(StorePermission::OrdersAccept));
        $this->assertTrue(StoreRole::Manager->hasPermission(StorePermission::MenuManage));
        $this->assertTrue(StoreRole::Manager->hasPermission(StorePermission::ReportsView));
        $this->assertFalse(StoreRole::Manager->hasPermission(StorePermission::StaffManage));
        $this->assertNotContains(StorePermission::StaffManage->value, StoreRole::Manager->permissionValues());
    }

    public function test_kitchen_can_view_and_mark_ready_but_cannot_accept_or_complete(): void
    {
        $this->assertTrue(StoreRole::Kitchen->hasPermission(StorePermission::OrdersView));
        $this->assertTrue(StoreRole::Kitchen->hasPermission(StorePermission::OrdersReady));
        $this->assertFalse(StoreRole::Kitchen->hasPermission(StorePermission::OrdersAccept));
        $this->assertFalse(StoreRole::Kitchen->hasPermission(StorePermission::OrdersComplete));
        $this->assertFalse(StoreRole::Kitchen->hasPermission(StorePermission::TablesManage));
    }

    public function test_cashier_can_process_orders_and_tables_but_not_manage_menu_or_staff(): void
    {
        $this->assertTrue(StoreRole::Cashier->hasPermission(StorePermission::OrdersAccept));
        $this->assertTrue(StoreRole::Cashier->hasPermission(StorePermission::OrdersComplete));
        $this->assertTrue(StoreRole::Cashier->hasPermission(StorePermission::TablesClean));
        $this->assertFalse(StoreRole::Cashier->hasPermission(StorePermission::MenuManage));
        $this->assertFalse(StoreRole::Cashier->hasPermission(StorePermission::StaffManage));
    }
}
