<?php

declare(strict_types=1);

namespace App\Services\Tables;

use App\Enums\ErrorCode;
use App\Enums\StorePermission;
use App\Enums\TableStatus;
use App\Exceptions\BizException;
use App\Models\DiningTable;
use App\Models\User;
use App\Services\Admin\StoreAccessService;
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
            'items' => $tables->map(fn (DiningTable $table): array => $this->presentTable($table))->all(),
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
