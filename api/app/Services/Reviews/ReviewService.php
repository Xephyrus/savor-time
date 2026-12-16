<?php

declare(strict_types=1);

namespace App\Services\Reviews;

use App\Enums\ErrorCode;
use App\Enums\OrderStatus;
use App\Enums\StorePermission;
use App\Exceptions\BizException;
use App\Models\Order;
use App\Models\OrderReview;
use App\Models\User;
use App\Services\Admin\StoreAccessService;
use App\Support\Type;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ReviewService
{
    public function __construct(private readonly StoreAccessService $access) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function create(User $user, string $orderNo, array $data): array
    {
        $review = DB::transaction(function () use ($user, $orderNo, $data): OrderReview {
            $order = Order::query()
                ->where('order_no', $orderNo)
                ->where('user_id', $user->getKey())
                ->lockForUpdate()
                ->first();

            if (! $order instanceof Order) {
                throw new BizException(ErrorCode::NotFound);
            }

            if ($order->status !== OrderStatus::Completed) {
                throw new BizException(ErrorCode::BadRequest, '只有已完成订单可以评价');
            }

            if (OrderReview::query()->where('order_id', $order->getKey())->exists()) {
                throw new BizException(ErrorCode::BadRequest, '该订单已评价，不能重复提交');
            }

            return OrderReview::query()->create([
                'store_id' => $order->store_id,
                'user_id' => $user->getKey(),
                'order_id' => $order->getKey(),
                'rating' => (int) $data['rating'],
                'content' => $this->nullableString($data['content'] ?? null),
                'images' => $data['images'] ?? null,
            ]);
        });

        return $this->presentCustomerReview($review);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function showForOrder(User $user, string $orderNo): ?array
    {
        $order = Order::query()
            ->where('order_no', $orderNo)
            ->where('user_id', $user->getKey())
            ->first();

        if (! $order instanceof Order) {
            throw new BizException(ErrorCode::NotFound);
        }

        $review = OrderReview::query()->where('order_id', $order->getKey())->first();

        return $review instanceof OrderReview ? $this->presentCustomerReview($review) : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function storeList(User $staff, array $data): array
    {
        $storeId = (int) $data['store_id'];
        $this->access->authorize($staff, $storeId, StorePermission::OrdersView);
        $perPage = max(1, min(50, (int) ($data['per_page'] ?? 20)));
        $query = OrderReview::query()
            ->where('store_id', $storeId)
            ->with(['user', 'order:id,order_no']);

        if (isset($data['rating'])) {
            $query->where('rating', (int) $data['rating']);
        }

        /** @var LengthAwarePaginator<int, OrderReview> $paginator */
        $paginator = $query->orderByDesc('id')->paginate($perPage);
        $average = OrderReview::query()->where('store_id', $storeId)->avg('rating');

        return [
            'items' => $paginator->getCollection()
                ->map(fn (mixed $review): array => $this->presentStoreReview(Type::as($review, OrderReview::class)))
                ->values()
                ->all(),
            'total' => $paginator->total(),
            'page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'average_rating' => $average === null ? null : round((float) $average, 2),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function reply(User $staff, OrderReview $review, array $data): array
    {
        $this->access->authorize($staff, (int) $review->store_id, StorePermission::OrdersView);
        $review->reply = trim((string) $data['reply']);
        $review->replied_at = new Carbon;
        $review->save();

        return $this->presentStoreReview($review->load(['user', 'order:id,order_no']));
    }

    /**
     * @return array<string, mixed>
     */
    private function presentCustomerReview(OrderReview $review): array
    {
        return [
            'id' => $review->getKey(),
            'rating' => $review->rating,
            'content' => $review->content,
            'images' => $review->images ?? [],
            'reply' => $review->reply,
            'replied_at' => $review->replied_at?->toIso8601String(),
            'created_at' => $review->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentStoreReview(OrderReview $review): array
    {
        return [
            ...$this->presentCustomerReview($review),
            'order_no' => $review->order?->order_no,
            'user' => [
                'id' => $review->user?->getKey(),
                'nickname' => $review->user?->nickname ?? '顾客',
                'avatar_url' => $review->user?->avatar_url,
            ],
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
