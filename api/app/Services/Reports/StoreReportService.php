<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\ErrorCode;
use App\Enums\OrderStatus;
use App\Enums\StorePermission;
use App\Exceptions\BizException;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Services\Admin\StoreAccessService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class StoreReportService
{
    public function __construct(private readonly StoreAccessService $access) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function get(User $user, array $filters): array
    {
        $storeId = (int) $filters['store_id'];
        $this->access->authorize($user, $storeId, StorePermission::ReportsView);
        $store = Store::query()->find($storeId);

        if (! $store instanceof Store) {
            throw new BizException(ErrorCode::StoreUnavailable);
        }

        $timezone = (string) config('app.timezone');
        $endDate = isset($filters['end_date'])
            ? Carbon::createFromFormat('Y-m-d', (string) $filters['end_date'], $timezone)->endOfDay()
            : now($timezone)->endOfDay();
        $startDate = isset($filters['start_date'])
            ? Carbon::createFromFormat('Y-m-d', (string) $filters['start_date'], $timezone)->startOfDay()
            : $endDate->copy()->subDays(6)->startOfDay();
        $createdOrders = Order::query()
            ->where('store_id', $storeId)
            ->whereBetween('created_at', [$startDate, $endDate]);
        $paidOrders = Order::query()
            ->where('store_id', $storeId)
            ->whereBetween('paid_at', [$startDate, $endDate]);
        $paidOrderCount = (clone $paidOrders)->count();
        $revenue = (int) (clone $paidOrders)->sum('paid_amount');
        $refundAmount = (int) (clone $paidOrders)->sum('refund_amount');
        $statusRows = (clone $createdOrders)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $statusCounts = [];

        foreach (OrderStatus::cases() as $status) {
            $statusCounts[$status->value] = (int) ($statusRows[$status->value] ?? 0);
        }

        $dailyCreated = (clone $createdOrders)
            ->selectRaw('DATE(created_at) as report_date, COUNT(*) as aggregate')
            ->groupBy('report_date')
            ->pluck('aggregate', 'report_date');
        $dailyPaid = (clone $paidOrders)
            ->selectRaw('DATE(paid_at) as report_date, COUNT(*) as paid_order_count, SUM(paid_amount) as revenue_amount, SUM(refund_amount) as refund_amount')
            ->groupBy('report_date')
            ->get()
            ->keyBy('report_date');
        $daily = [];
        $cursor = $startDate->copy()->startOfDay();

        while ($cursor->lte($endDate)) {
            $key = $cursor->toDateString();
            $row = $dailyPaid->get($key);
            $daily[] = [
                'date' => $key,
                'order_count' => (int) ($dailyCreated[$key] ?? 0),
                'paid_order_count' => (int) ($row->paid_order_count ?? 0),
                'revenue_amount' => (int) ($row->revenue_amount ?? 0),
                'refund_amount' => (int) ($row->refund_amount ?? 0),
            ];
            $cursor->addDay();
        }

        $topDishes = DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->where('o.store_id', $storeId)
            ->whereBetween('o.paid_at', [$startDate, $endDate])
            ->groupBy('oi.dish_name')
            ->selectRaw('oi.dish_name, SUM(oi.quantity) as quantity, SUM(oi.amount) as amount')
            ->orderByDesc('quantity')
            ->orderBy('oi.dish_name')
            ->limit(10)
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
            'store' => ['id' => $store->getKey(), 'name' => $store->name],
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'summary' => [
                'order_count' => (clone $createdOrders)->count(),
                'paid_order_count' => $paidOrderCount,
                'revenue_amount' => $revenue,
                'refund_amount' => $refundAmount,
                'net_revenue_amount' => $revenue - $refundAmount,
                'average_ticket_amount' => $paidOrderCount > 0 ? (int) round($revenue / $paidOrderCount) : 0,
                'refund_order_count' => (clone $paidOrders)->where('refund_amount', '>', 0)->count(),
            ],
            'status_counts' => $statusCounts,
            'daily' => $daily,
            'top_dishes' => $topDishes,
        ];
    }
}
