<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\ErrorCode;
use App\Enums\OrderStatus;
use App\Enums\StorePermission;
use App\Enums\TableStatus;
use App\Exceptions\BizException;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Services\Admin\StoreAccessService;
use Illuminate\Support\Facades\DB;

final class StoreDashboardService
{
    public function __construct(private readonly StoreAccessService $access) {}

    /**
     * @return array<string, mixed>
     */
    public function get(User $user, int $storeId): array
    {
        $this->access->authorize($user, $storeId, StorePermission::ReportsView);
        $store = Store::query()->find($storeId);

        if (! $store instanceof Store) {
            throw new BizException(ErrorCode::StoreUnavailable);
        }

        $start = now()->startOfDay();
        $end = now()->endOfDay();
        $todayOrders = Order::query()
            ->where('store_id', $storeId)
            ->whereBetween('created_at', [$start, $end]);
        $statusRows = (clone $todayOrders)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $statusCounts = [];

        foreach (OrderStatus::cases() as $status) {
            $statusCounts[$status->value] = (int) ($statusRows[$status->value] ?? 0);
        }

        $paidOrders = Order::query()
            ->where('store_id', $storeId)
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$start, $end]);
        $paidOrderCount = (clone $paidOrders)->count();
        $revenue = (int) (clone $paidOrders)->sum('paid_amount');
        $tableRows = DiningTable::query()
            ->where('store_id', $storeId)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $tableCounts = ['total' => (int) $tableRows->sum()];

        foreach (TableStatus::cases() as $status) {
            $key = match ($status) {
                TableStatus::Free => 'free',
                TableStatus::Occupied => 'occupied',
                TableStatus::NeedsCleaning => 'needs_cleaning',
            };
            $tableCounts[$key] = (int) ($tableRows[$status->value] ?? 0);
        }

        $topDishes = DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->where('o.store_id', $storeId)
            ->whereNotNull('o.paid_at')
            ->whereBetween('o.paid_at', [$start, $end])
            ->groupBy('oi.dish_name')
            ->selectRaw('oi.dish_name, SUM(oi.quantity) as quantity, SUM(oi.amount) as amount')
            ->orderByDesc('quantity')
            ->orderBy('oi.dish_name')
            ->limit(5)
            ->get()
            ->map(static function (object $row): array {
                return [
                    'dish_name' => (string) $row->dish_name,
                    'quantity' => (int) $row->quantity,
                    'amount' => (int) $row->amount,
                ];
            })
            ->all();

        return [
            'date' => $start->toDateString(),
            'order_count' => (clone $todayOrders)->count(),
            'paid_order_count' => $paidOrderCount,
            'revenue_amount' => $revenue,
            'average_ticket_amount' => $paidOrderCount > 0 ? (int) round($revenue / $paidOrderCount) : 0,
            'status_counts' => $statusCounts,
            'table_counts' => $tableCounts,
            'top_dishes' => $topDishes,
        ];
    }
}
