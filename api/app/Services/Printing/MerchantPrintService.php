<?php

declare(strict_types=1);

namespace App\Services\Printing;

use App\Enums\ErrorCode;
use App\Enums\StorePermission;
use App\Exceptions\BizException;
use App\Models\PrintJob;
use App\Models\User;
use App\Services\Admin\StoreAccessService;

final class MerchantPrintService
{
    public function __construct(
        private readonly StoreAccessService $access,
        private readonly PrintService $print,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function list(User $user, array $filters = []): array
    {
        $storeIds = $this->access->requireAnyStore($user, StorePermission::OrdersView);

        if (isset($filters['store_id'])) {
            $storeId = (int) $filters['store_id'];

            if (! in_array($storeId, $storeIds, true)) {
                throw new BizException(ErrorCode::NotFound);
            }

            $storeIds = [$storeId];
        }

        $perPage = max(1, min(50, (int) ($filters['per_page'] ?? 20)));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $query = PrintJob::query()
            ->whereIn('store_id', $storeIds)
            ->with('order')
            ->orderByDesc('id');

        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', (int) $filters['status']);
        }

        if (isset($filters['job_type']) && $filters['job_type'] !== '') {
            $query->where('job_type', (int) $filters['job_type']);
        }

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        return [
            'items' => array_map(
                fn (PrintJob $job): array => $this->present($job),
                $paginator->items(),
            ),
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
    public function retry(User $user, PrintJob $job): array
    {
        $this->access->authorize($user, $job->store_id, StorePermission::OrdersView);
        $this->print->retry($job);

        return $this->present($job->fresh('order'));
    }

    /**
     * @return array<string, mixed>
     */
    public function present(PrintJob $job): array
    {
        $job->loadMissing('order');
        $statusLabels = [
            PrintJob::STATUS_PENDING => '待打印',
            PrintJob::STATUS_SUCCESS => '打印成功',
            PrintJob::STATUS_FAILED => '打印失败',
        ];
        $typeLabels = [
            PrintJob::TYPE_KITCHEN => '后厨单',
            PrintJob::TYPE_FRONT => '前台小票',
        ];

        return [
            'id' => $job->getKey(),
            'store_id' => $job->store_id,
            'order_id' => $job->order_id,
            'order_no' => $job->order?->order_no,
            'job_type' => $job->job_type,
            'job_type_label' => $typeLabels[$job->job_type] ?? '打印任务',
            'status' => $job->status,
            'status_label' => $statusLabels[$job->status] ?? '未知状态',
            'retry_count' => $job->retry_count,
            'last_error' => $job->last_error,
            'next_retry_at' => $job->next_retry_at?->toIso8601String(),
            'printer_id' => $job->printer_id,
            'created_at' => $job->created_at?->toIso8601String(),
        ];
    }
}
