<?php

declare(strict_types=1);

namespace App\Services\Tables;

use App\Enums\ErrorCode;
use App\Enums\OrderStatus;
use App\Enums\StorePermission;
use App\Enums\TableStatus;
use App\Exceptions\BizException;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\User;
use App\Services\Admin\StoreAccessService;
use App\Support\Type;
use Illuminate\Support\Facades\DB;

final class TableService
{
    public function __construct(private readonly StoreAccessService $access) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function list(User $user, array $filters = []): array
    {
        $storeIds = $this->access->requireAnyStore($user, StorePermission::TablesManage);

        if (isset($filters['store_id'])) {
            $storeId = (int) $filters['store_id'];

            if (! in_array($storeId, $storeIds, true)) {
                throw new BizException(ErrorCode::NotFound);
            }

            $storeIds = [$storeId];
        }

        $tables = DiningTable::query()
            ->whereIn('store_id', $storeIds)
            ->orderBy('store_id')
            ->orderBy('area_name')
            ->orderBy('table_no')
            ->get();

        return [
            'items' => $tables->map(
                fn (mixed $table): array => $this->presentTable(Type::as($table, DiningTable::class))
            )->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function clean(User $user, DiningTable $table): array
    {
        return DB::transaction(function () use ($user, $table): array {
            $locked = DiningTable::query()->whereKey($table->getKey())->lockForUpdate()->first();

            if (! $locked instanceof DiningTable) {
                throw new BizException(ErrorCode::TableNotFound);
            }

            $this->access->authorize($user, $locked->store_id, StorePermission::TablesClean);

            if ($locked->status === TableStatus::Occupied) {
                throw new BizException(ErrorCode::TableCannotClean);
            }

            if ($locked->status === TableStatus::NeedsCleaning) {
                $locked->status = TableStatus::Free;
                $locked->current_order_id = null;
                $locked->version++;
                $locked->save();
            }

            return $this->presentTable($locked);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function open(User $user, DiningTable $table): array
    {
        return DB::transaction(function () use ($user, $table): array {
            $locked = DiningTable::query()->whereKey($table->getKey())->lockForUpdate()->first();

            if (! $locked instanceof DiningTable) {
                throw new BizException(ErrorCode::TableNotFound);
            }

            $this->access->authorize($user, $locked->store_id, StorePermission::TablesManage);

            if ($locked->status === TableStatus::NeedsCleaning) {
                throw new BizException(ErrorCode::TableUnavailable);
            }

            if ($locked->status === TableStatus::Occupied) {
                if ($locked->current_order_id !== null) {
                    throw new BizException(ErrorCode::TableOccupied);
                }

                return $this->presentTable($locked);
            }

            $locked->status = TableStatus::Occupied;
            $locked->current_order_id = null;
            $locked->version++;
            $locked->save();

            return $this->presentTable($locked);
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function transfer(User $user, DiningTable $table, int $targetTableId): array
    {
        return $this->moveOrder($user, $table, $targetTableId, false);
    }

    /**
     * @return array<string, mixed>
     */
    public function merge(User $user, DiningTable $table, int $targetTableId): array
    {
        return $this->moveOrder($user, $table, $targetTableId, true);
    }

    /**
     * @return array<string, mixed>
     */
    private function moveOrder(
        User $user,
        DiningTable $table,
        int $targetTableId,
        bool $merge,
    ): array {
        $source = DiningTable::query()->whereKey($table->getKey())->first();

        if (! $source instanceof DiningTable) {
            throw new BizException(ErrorCode::TableNotFound);
        }

        $this->access->authorize($user, $source->store_id, StorePermission::TablesManage);

        if ($source->status !== TableStatus::Occupied || $source->current_order_id === null) {
            throw new BizException(ErrorCode::TableNotOccupied);
        }

        if ((int) $source->getKey() === $targetTableId) {
            throw new BizException(ErrorCode::BadRequest, '源桌台与目标桌台不能相同');
        }

        $orderId = (int) $source->current_order_id;

        return DB::transaction(function () use ($user, $source, $targetTableId, $merge, $orderId): array {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->first();

            if (! $order instanceof Order || $order->store_id !== $source->store_id) {
                throw new BizException(ErrorCode::TableNotOccupied);
            }

            $tables = DiningTable::query()
                ->whereIn('id', [$source->getKey(), $targetTableId])
                ->where('store_id', $source->store_id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $sourceLocked = $tables->get($source->getKey());
            $targetLocked = $tables->get($targetTableId);

            if (! $sourceLocked instanceof DiningTable || ! $targetLocked instanceof DiningTable) {
                throw new BizException(ErrorCode::TableNotFound);
            }

            $activeStatuses = [
                OrderStatus::WaitPay,
                OrderStatus::Paid,
                OrderStatus::Preparing,
                OrderStatus::Ready,
            ];

            if (
                $sourceLocked->status !== TableStatus::Occupied
                || (int) $sourceLocked->current_order_id !== $orderId
                || (int) $order->table_id !== (int) $sourceLocked->getKey()
                || ! in_array($order->status, $activeStatuses, true)
            ) {
                throw new BizException(ErrorCode::TableNotOccupied);
            }

            if ($merge) {
                if (
                    $targetLocked->status !== TableStatus::Occupied
                    || $targetLocked->current_order_id !== null
                ) {
                    throw new BizException(ErrorCode::TableMergeNotAllowed);
                }
            } else {
                if ($targetLocked->status === TableStatus::NeedsCleaning) {
                    throw new BizException(ErrorCode::TableUnavailable);
                }

                if ($targetLocked->current_order_id !== null || $targetLocked->status !== TableStatus::Free) {
                    throw new BizException(ErrorCode::TableOccupied);
                }
            }

            $sourceLocked->status = TableStatus::NeedsCleaning;
            $sourceLocked->current_order_id = null;
            $sourceLocked->version++;
            $sourceLocked->save();

            $targetLocked->status = TableStatus::Occupied;
            $targetLocked->current_order_id = $order->getKey();
            $targetLocked->version++;
            $targetLocked->save();

            $order->forceFill([
                'table_id' => $targetLocked->getKey(),
                'table_no' => $targetLocked->table_no,
            ])->save();

            $this->access->authorize($user, $source->store_id, StorePermission::TablesManage);

            return [
                'order' => [
                    'order_no' => $order->order_no,
                    'status' => $order->status->value,
                    'status_label' => $order->status->label(),
                    'table_id' => $order->table_id,
                    'table_no' => $order->table_no,
                ],
                'source_table' => $this->presentTable($sourceLocked->fresh()),
                'target_table' => $this->presentTable($targetLocked->fresh()),
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function presentTable(DiningTable $table): array
    {
        return [
            'id' => $table->getKey(),
            'store_id' => $table->store_id,
            'area_name' => $table->area_name,
            'table_no' => $table->table_no,
            'capacity' => $table->capacity,
            'status' => $table->status->value,
            'status_label' => $table->status->label(),
            'current_order_id' => $table->current_order_id,
            'version' => $table->version,
        ];
    }
}
