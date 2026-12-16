<?php

declare(strict_types=1);

namespace App\Enums;

enum StorePermission: string
{
    case OrdersView = 'orders.view';
    case OrdersAccept = 'orders.accept';
    case OrdersReady = 'orders.ready';
    case OrdersComplete = 'orders.complete';
    case OrdersRefund = 'orders.refund';
    case MenuManage = 'menu.manage';
    case TablesManage = 'tables.manage';
    case TablesClean = 'tables.clean';
    case StaffManage = 'staff.manage';
    case ReportsView = 'reports.view';
    case MarketingManage = 'marketing.manage';
}
