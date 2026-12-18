<?php

declare(strict_types=1);

namespace App\Services\Operations;

use App\Enums\ErrorCode;
use App\Enums\StorePermission;
use App\Exceptions\BizException;
use App\Models\Order;
use App\Models\Store;
use App\Models\StoreShift;
use App\Models\User;
use App\Services\Admin\StoreAccessService;
use App\Support\Type;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ShiftService
{
    public function __construct(private readonly StoreAccessService $access) {}

    /**
     * @return array<string, mixed>|null
     */
    public function current(User $staff, int $storeId): ?array
    {
        $this->access->authorize($staff, $storeId, StorePermission::OrdersView);
        $shift = StoreShift::query()
            ->where('store_id', $storeId)
            ->where('status', StoreShift::STATUS_OPEN)
            ->with(['opener', 'closer'])
            ->orderByDesc('id')
            ->first();

        return $shift instanceof StoreShift ? $this->present($shift, true) : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function history(User $staff, array $data): array
    {
        $storeId = (int) $data['store_id'];
        $this->access->authorize($staff, $storeId, StorePermission::OrdersView);
        $perPage = max(1, min(50, (int) ($data['per_page'] ?? 20)));
        $paginator = StoreShift::query()
            ->where('store_id', $storeId)
            ->with(['opener', 'closer'])
            ->orderByDesc('opened_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        return [
            'items' => $paginator->getCollection()
                ->map(fn (mixed $shift): array => $this->present(
                    Type::as($shift, StoreShift::class),
                    Type::as($shift, StoreShift::class)->status === StoreShift::STATUS_OPEN,
                ))
                ->values()
                ->all(),
            'total' => $paginator->total(),
            'page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function open(User $staff, array $data): array
    {
        $storeId = (int) $data['store_id'];
        $this->access->authorize($staff, $storeId, StorePermission::OrdersView);
        $shift = DB::transaction(function () use ($staff, $storeId, $data): StoreShift {
            $store = Store::query()->whereKey($storeId)->lockForUpdate()->first();

            if (! $store instanceof Store) {
                throw new BizException(ErrorCode::StoreUnavailable);
            }

            $alreadyOpen = StoreShift::query()
                ->where('store_id', $storeId)
                ->where('status', StoreShift::STATUS_OPEN)
                ->lockForUpdate()
                ->first();

            if ($alreadyOpen instanceof StoreShift) {
                throw new BizException(ErrorCode::BadRequest, '当前门店已有未结束的交接班，请先结束当班');
            }

            return StoreShift::query()->create([
                'store_id' => $storeId,
                'opened_by_user_id' => $staff->getKey(),
                'status' => StoreShift::STATUS_OPEN,
                'opening_note' => $this->nullableString($data['note'] ?? null),
                'opened_at' => new Carbon,
                'summary' => null,
            ]);
        });

        return $this->present($shift->load(['opener', 'closer']), true);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function close(User $staff, int $shiftId, array $data): array
    {
        $shift = DB::transaction(function () use ($staff, $shiftId, $data): StoreShift {
            $shift = StoreShift::query()->lockForUpdate()->find($shiftId);

            if (! $shift instanceof StoreShift) {
                throw new BizException(ErrorCode::NotFound);
            }

            $this->access->authorize($staff, (int) $shift->store_id, StorePermission::OrdersView);

            if ($shift->status !== StoreShift::STATUS_OPEN) {
                throw new BizException(ErrorCode::BadRequest, '该交接班已结束');
            }

            $closedAt = new Carbon;
            $shift->fill([
                'status' => StoreShift::STATUS_CLOSED,
                'closed_by_user_id' => $staff->getKey(),
                'closing_note' => $this->nullableString($data['note'] ?? null),
                'closed_at' => $closedAt,
                'summary' => $this->buildSummary($shift, $closedAt),
            ]);
            $shift->save();

            return $shift;
        });

        return $this->present($shift->load(['opener', 'closer']), false);
    }

    /**
     * @return array{orders_count: int, completed_orders_count: int, paid_amount: int, refund_amount: int, net_amount: int}
     */
    private function buildSummary(StoreShift $shift, Carbon $until): array
    {
        $base = Order::query()
            ->where('store_id', $shift->store_id)
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', $shift->opened_at)
            ->where('paid_at', '<=', $until);
        $ordersCount = (clone $base)->count();
        $completedCount = (clone $base)
            ->whereNotNull('completed_at')
            ->where('completed_at', '<=', $until)
            ->count();
        $paidAmount = (int) (clone $base)->sum('paid_amount');
        $refundAmount = (int) (clone $base)->sum('refund_amount');

        return [
            'orders_count' => $ordersCount,
            'completed_orders_count' => $completedCount,
            'paid_amount' => $paidAmount,
            'refund_amount' => $refundAmount,
            'net_amount' => $paidAmount - $refundAmount,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(StoreShift $shift, bool $live): array
    {
        $summary = $live ? $this->buildSummary($shift, new Carbon) : ($shift->summary ?? []);

        return [
            'id' => $shift->getKey(),
            'store_id' => $shift->store_id,
            'status' => $shift->status,
            'status_label' => $shift->status === StoreShift::STATUS_OPEN ? '当班中' : '已结束',
            'opening_note' => $shift->opening_note,
            'closing_note' => $shift->closing_note,
            'opened_at' => $shift->opened_at?->toIso8601String(),
            'closed_at' => $shift->closed_at?->toIso8601String(),
            'opened_by' => $this->presentUser($shift->opener),
            'closed_by' => $this->presentUser($shift->closer),
            'summary' => [
                'orders_count' => (int) ($summary['orders_count'] ?? 0),
                'completed_orders_count' => (int) ($summary['completed_orders_count'] ?? 0),
                'paid_amount' => (int) ($summary['paid_amount'] ?? 0),
                'refund_amount' => (int) ($summary['refund_amount'] ?? 0),
                'net_amount' => (int) ($summary['net_amount'] ?? 0),
            ],
        ];
    }

    /**
     * @return array{id: int|null, name: string|null}|null
     */
    private function presentUser(?User $user): ?array
    {
        if (! $user instanceof User) {
            return null;
        }

        return [
            'id' => $user->getKey(),
            'name' => $user->name,
        ];
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
