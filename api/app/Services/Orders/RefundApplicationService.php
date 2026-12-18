<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Enums\ErrorCode;
use App\Enums\OrderStatus;
use App\Enums\StorePermission;
use App\Exceptions\BizException;
use App\Models\Order;
use App\Models\OrderRefundApplication;
use App\Models\User;
use App\Services\Admin\StoreAccessService;
use App\Services\Payment\RefundService;
use App\Support\Type;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class RefundApplicationService
{
    public function __construct(
        private readonly StoreAccessService $access,
        private readonly RefundService $refunds,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function submit(User $user, string $orderNo, string $reason): array
    {
        $application = DB::transaction(function () use ($user, $orderNo, $reason): OrderRefundApplication {
            $order = Order::query()
                ->where('order_no', $orderNo)
                ->where('user_id', $user->getKey())
                ->lockForUpdate()
                ->first();

            if (! $order instanceof Order) {
                throw new BizException(ErrorCode::NotFound);
            }

            if (! in_array($order->status, [OrderStatus::Paid, OrderStatus::Preparing, OrderStatus::Ready], true)) {
                throw new BizException(ErrorCode::OrderNotRefundable);
            }

            $hasOpenApplication = OrderRefundApplication::query()
                ->where('order_id', $order->getKey())
                ->whereIn('status', [
                    OrderRefundApplication::STATUS_PENDING,
                    OrderRefundApplication::STATUS_APPROVED,
                ])
                ->exists();

            if ($hasOpenApplication) {
                throw new BizException(ErrorCode::RefundApplicationExists);
            }

            return OrderRefundApplication::query()->create([
                'store_id' => $order->store_id,
                'order_id' => $order->getKey(),
                'user_id' => $user->getKey(),
                'reason' => trim($reason),
                'status' => OrderRefundApplication::STATUS_PENDING,
            ]);
        });

        return $this->presentCustomer($application->load('order:id,order_no'));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function latestForOrder(User $user, string $orderNo): ?array
    {
        $order = Order::query()
            ->where('order_no', $orderNo)
            ->where('user_id', $user->getKey())
            ->first();

        if (! $order instanceof Order) {
            throw new BizException(ErrorCode::NotFound);
        }

        $application = OrderRefundApplication::query()
            ->where('order_id', $order->getKey())
            ->orderByDesc('id')
            ->first();

        return $application instanceof OrderRefundApplication
            ? $this->presentCustomer($application->load('order:id,order_no'))
            : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function storeList(User $staff, array $data): array
    {
        $storeId = (int) $data['store_id'];
        $this->access->authorize($staff, $storeId, StorePermission::OrdersRefund);
        $perPage = max(1, min(50, (int) ($data['per_page'] ?? 20)));
        $query = OrderRefundApplication::query()
            ->where('store_id', $storeId)
            ->with(['order', 'user', 'reviewer']);

        if (isset($data['status'])) {
            $query->where('status', (int) $data['status']);
        }

        $paginator = $query
            ->orderBy('status')
            ->orderByDesc('id')
            ->paginate($perPage);

        return [
            'items' => $paginator->getCollection()
                ->map(fn (mixed $application): array => $this->presentStore(
                    Type::as($application, OrderRefundApplication::class),
                ))
                ->values()
                ->all(),
            'total' => $paginator->total(),
            'page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function approve(User $staff, int $applicationId): array
    {
        $application = OrderRefundApplication::query()->find($applicationId);

        if (! $application instanceof OrderRefundApplication) {
            throw new BizException(ErrorCode::NotFound);
        }

        $this->access->authorize($staff, (int) $application->store_id, StorePermission::OrdersRefund);

        if ($application->status !== OrderRefundApplication::STATUS_PENDING) {
            throw new BizException(ErrorCode::BadRequest, '该退款申请已处理');
        }

        $order = $application->order;

        if (! $order instanceof Order) {
            throw new BizException(ErrorCode::NotFound);
        }

        // RefundService owns order / refund transaction locking and WeChat
        // idempotency; only mark the application approved after it accepts.
        $result = $this->refunds->request($staff, $order->order_no, $application->reason);
        $application->forceFill([
            'status' => OrderRefundApplication::STATUS_APPROVED,
            'review_note' => '已同意退款',
            'reviewed_by_user_id' => $staff->getKey(),
            'reviewed_at' => new Carbon,
        ])->save();

        return [
            'application' => $this->presentStore($application->fresh(['order', 'user', 'reviewer'])),
            'order' => $result['order'],
            'refund' => $result['refund'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function reject(User $staff, int $applicationId, string $note): array
    {
        $application = OrderRefundApplication::query()->find($applicationId);

        if (! $application instanceof OrderRefundApplication) {
            throw new BizException(ErrorCode::NotFound);
        }

        $this->access->authorize($staff, (int) $application->store_id, StorePermission::OrdersRefund);

        if ($application->status !== OrderRefundApplication::STATUS_PENDING) {
            throw new BizException(ErrorCode::BadRequest, '该退款申请已处理');
        }

        $application->forceFill([
            'status' => OrderRefundApplication::STATUS_REJECTED,
            'review_note' => trim($note),
            'reviewed_by_user_id' => $staff->getKey(),
            'reviewed_at' => new Carbon,
        ])->save();

        return $this->presentStore($application->fresh(['order', 'user', 'reviewer']));
    }

    /**
     * @return array<string, mixed>
     */
    private function presentCustomer(OrderRefundApplication $application): array
    {
        return [
            'id' => $application->getKey(),
            'order_no' => $application->order?->order_no,
            'reason' => $application->reason,
            'status' => $application->status,
            'status_label' => $this->statusLabel($application->status),
            'review_note' => $application->review_note,
            'reviewed_at' => $application->reviewed_at?->toIso8601String(),
            'created_at' => $application->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentStore(OrderRefundApplication $application): array
    {
        return [
            'id' => $application->getKey(),
            'store_id' => $application->store_id,
            'order_no' => $application->order?->order_no,
            'order' => $application->order instanceof Order ? [
                'id' => $application->order->getKey(),
                'status' => $application->order->status?->value,
                'status_label' => $application->order->status?->label(),
                'total_amount' => $application->order->total_amount,
                'pay_amount' => $application->order->pay_amount,
                'paid_amount' => $application->order->paid_amount,
            ] : null,
            'user' => [
                'id' => $application->user?->getKey(),
                'nickname' => $application->user?->nickname,
                'name' => $application->user?->name,
                'phone' => $application->user?->phone,
            ],
            'reason' => $application->reason,
            'status' => $application->status,
            'status_label' => $this->statusLabel($application->status),
            'review_note' => $application->review_note,
            'reviewed_by' => $application->reviewer instanceof User ? [
                'id' => $application->reviewer->getKey(),
                'name' => $application->reviewer->name,
            ] : null,
            'reviewed_at' => $application->reviewed_at?->toIso8601String(),
            'created_at' => $application->created_at?->toIso8601String(),
        ];
    }

    private function statusLabel(int $status): string
    {
        return match ($status) {
            OrderRefundApplication::STATUS_PENDING => '待处理',
            OrderRefundApplication::STATUS_APPROVED => '已同意退款',
            OrderRefundApplication::STATUS_REJECTED => '已拒绝',
            default => '未知状态',
        };
    }
}
