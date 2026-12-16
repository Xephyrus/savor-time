<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Enums\ErrorCode;
use App\Enums\OrderStatus;
use App\Enums\StorePermission;
use App\Enums\TableStatus;
use App\Exceptions\BizException;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\User;
use App\Services\Admin\StoreAccessService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class MerchantOrderService
{
    public function __construct(
        private readonly OrderService $orders,
        private readonly OrderStateMachine $stateMachine,
        private readonly StoreAccessService $access,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function list(User $user, array $filters): array
    {
        $storeIds = $this->access->requireAnyStore($user, StorePermission::OrdersView);

        if (isset($filters['store_id'])) {
            $storeId = (int) $filters['store_id'];

            if (! in_array($storeId, $storeIds, true)) {
                throw new BizException(ErrorCode::NotFound);
            }

            $storeIds = [$storeId];
        }

        $perPage = max(1, min(50, (int) ($filters['per_page'] ?? 15)));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $query = Order::query()
            ->whereIn('store_id', $storeIds)
            ->with(['items', 'store'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);
        /** @var list<Order> $orders */
        $orders = $paginator->items();

        return [
            'items' => array_map(fn (Order $order): array => $this->presentMerchantOrder($order), $orders),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(User $user, string $orderNo): array
    {
        $order = $this->findOrder($orderNo);
        $this->access->authorize($user, $order->store_id, StorePermission::OrdersView);

        return $this->presentMerchantOrder($order);
    }

    /**
     * @return array<string, mixed>
     */
    public function accept(User $user, string $orderNo): array
    {
        return $this->advance(
            $user,
            $orderNo,
            StorePermission::OrdersAccept,
            OrderStatus::Paid,
            OrderStatus::Preparing,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function markReady(User $user, string $orderNo): array
    {
        return $this->advance(
            $user,
            $orderNo,
            StorePermission::OrdersReady,
            OrderStatus::Preparing,
            OrderStatus::Ready,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function complete(User $user, string $orderNo): array
    {
        return $this->advance(
            $user,
            $orderNo,
            StorePermission::OrdersComplete,
            OrderStatus::Ready,
            OrderStatus::Completed,
            ['completed_at' => new Carbon],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function verifyPickup(User $user, string $orderNo, string $pickupCode): array
    {
        return DB::transaction(function () use ($user, $orderNo, $pickupCode): array {
            $order = Order::query()->where('order_no', $orderNo)->lockForUpdate()->first();

            if (! $order instanceof Order) {
                throw new BizException(ErrorCode::NotFound);
            }

            $this->access->authorize($user, $order->store_id, StorePermission::OrdersComplete);

            if ($order->status !== OrderStatus::Ready) {
                throw new BizException(ErrorCode::OrderNotReadyToComplete);
            }

            if (
                ! is_string($order->pickup_code)
                || $order->pickup_code === ''
                || ! hash_equals($order->pickup_code, strtoupper(trim($pickupCode)))
            ) {
                throw new BizException(ErrorCode::PickupCodeInvalid);
            }

            $updated = $this->stateMachine->transition($order, OrderStatus::Completed, [
                'completed_at' => new Carbon,
            ]);
            $this->markTableNeedsCleaning($updated);

            return $this->presentMerchantOrder($updated->fresh(['items', 'store']));
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function advance(
        User $user,
        string $orderNo,
        StorePermission $permission,
        OrderStatus $expected,
        OrderStatus $target,
        array $attributes = [],
    ): array {
        return DB::transaction(function () use ($user, $orderNo, $permission, $expected, $target, $attributes): array {
            $order = Order::query()->where('order_no', $orderNo)->lockForUpdate()->first();

            if (! $order instanceof Order) {
                throw new BizException(ErrorCode::NotFound);
            }

            $this->access->authorize($user, $order->store_id, $permission);

            if ($order->status !== $expected) {
                throw new BizException(ErrorCode::InvalidOrderTransition);
            }

            $updated = $this->stateMachine->transition($order, $target, $attributes);

            if ($target === OrderStatus::Completed) {
                $this->markTableNeedsCleaning($updated);
            }

            return $this->presentMerchantOrder($updated->fresh(['items', 'store']));
        });
    }

    private function markTableNeedsCleaning(Order $order): void
    {
        if ($order->table_id === null) {
            return;
        }

        $table = DiningTable::query()
            ->whereKey($order->table_id)
            ->where('store_id', $order->store_id)
            ->lockForUpdate()
            ->first();

        if (
            $table instanceof DiningTable
            && $table->status === TableStatus::Occupied
            && (int) $table->current_order_id === (int) $order->getKey()
        ) {
            $table->status = TableStatus::NeedsCleaning;
            $table->current_order_id = null;
            $table->version++;
            $table->save();
        }
    }

    private function findOrder(string $orderNo): Order
    {
        $order = Order::query()
            ->where('order_no', $orderNo)
            ->with(['items', 'store'])
            ->first();

        if (! $order instanceof Order) {
            throw new BizException(ErrorCode::NotFound);
        }

        return $order;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentMerchantOrder(Order $order): array
    {
        $order->loadMissing(['items', 'store']);

        return [
            ...$this->orders->present($order),
            'store_name' => $order->store?->name,
        ];
    }
}
