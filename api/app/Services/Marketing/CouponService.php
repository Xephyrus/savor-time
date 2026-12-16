<?php

declare(strict_types=1);

namespace App\Services\Marketing;

use App\Enums\CouponType;
use App\Enums\ErrorCode;
use App\Enums\StorePermission;
use App\Exceptions\BizException;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Models\UserCoupon;
use App\Services\Admin\StoreAccessService;
use App\Support\Type;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class CouponService
{
    public function __construct(private readonly StoreAccessService $access) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function storeList(User $user, array $filters): array
    {
        $storeId = (int) $filters['store_id'];
        $this->access->authorize($user, $storeId, StorePermission::MarketingManage);
        $query = Coupon::query()
            ->where('store_id', $storeId)
            ->withCount('userCoupons as issued_count')
            ->orderByDesc('id');

        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', (int) $filters['status']);
        }

        return [
            'items' => $query->get()
                ->map(fn (mixed $coupon): array => $this->presentCoupon(Type::as($coupon, Coupon::class)))
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function create(User $user, array $data): array
    {
        $storeId = (int) $data['store_id'];
        $this->access->authorize($user, $storeId, StorePermission::MarketingManage);
        $this->assertDateRange($data['starts_at'] ?? null, $data['ends_at'] ?? null);
        $coupon = Coupon::query()->create([
            'store_id' => $storeId,
            'name' => $data['name'],
            'type' => CouponType::Fixed,
            'amount' => (int) $data['amount'],
            'min_order_amount' => (int) ($data['min_order_amount'] ?? 0),
            'total_quantity' => (int) ($data['total_quantity'] ?? 0),
            'per_user_limit' => (int) ($data['per_user_limit'] ?? 1),
            'starts_at' => $data['starts_at'] ?? null,
            'ends_at' => $data['ends_at'] ?? null,
            'status' => (int) ($data['status'] ?? 1),
        ]);
        $coupon->loadCount('userCoupons as issued_count');

        return $this->presentCoupon($coupon);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function update(User $user, Coupon $coupon, array $data): array
    {
        $this->access->authorize($user, $coupon->store_id, StorePermission::MarketingManage);
        $startsAt = array_key_exists('starts_at', $data)
            ? ($data['starts_at'] !== null ? Carbon::parse((string) $data['starts_at']) : null)
            : $coupon->starts_at;
        $endsAt = array_key_exists('ends_at', $data)
            ? ($data['ends_at'] !== null ? Carbon::parse((string) $data['ends_at']) : null)
            : $coupon->ends_at;
        $this->assertDateRange($startsAt, $endsAt);
        $coupon->fill(Arr::only($data, [
            'name',
            'amount',
            'min_order_amount',
            'total_quantity',
            'per_user_limit',
            'starts_at',
            'ends_at',
            'status',
        ]));
        $coupon->save();
        $coupon->loadCount('userCoupons as issued_count');

        return $this->presentCoupon($coupon);
    }

    public function delete(User $user, Coupon $coupon): void
    {
        $this->access->authorize($user, $coupon->store_id, StorePermission::MarketingManage);

        if ($coupon->userCoupons()->exists()) {
            throw new BizException(ErrorCode::CouponHasClaims);
        }

        $coupon->delete();
    }

    /**
     * @return array<string, mixed>
     */
    public function available(int $storeId): array
    {
        $store = Store::query()->find($storeId);

        if (! $store instanceof Store || ! $store->isActive()) {
            throw new BizException(ErrorCode::StoreUnavailable);
        }

        $coupons = Coupon::query()
            ->where('store_id', $storeId)
            ->where('status', 1)
            ->where(static function ($query): void {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', now());
            })
            ->where(static function ($query): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>=', now());
            })
            ->withCount('userCoupons as issued_count')
            ->orderBy('ends_at')
            ->orderBy('id')
            ->get();

        return [
            'items' => $coupons->map(
                fn (mixed $coupon): array => $this->presentCoupon(Type::as($coupon, Coupon::class))
            )->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function claim(User $user, Coupon $coupon): array
    {
        return DB::transaction(function () use ($user, $coupon): array {
            $locked = Coupon::query()->whereKey($coupon->getKey())->lockForUpdate()->first();

            if (! $locked instanceof Coupon || ! $locked->isCurrentlyValid()) {
                throw new BizException(ErrorCode::CouponInvalid);
            }

            $store = Store::query()->find($locked->store_id);

            if (! $store instanceof Store || ! $store->isActive()) {
                throw new BizException(ErrorCode::StoreUnavailable);
            }

            $issued = UserCoupon::query()->where('coupon_id', $locked->getKey())->count();

            if ($locked->total_quantity > 0 && $issued >= $locked->total_quantity) {
                throw new BizException(ErrorCode::CouponExhausted);
            }

            $claimed = UserCoupon::query()
                ->where('coupon_id', $locked->getKey())
                ->where('user_id', $user->getKey())
                ->count();

            if ($claimed >= $locked->per_user_limit) {
                throw new BizException(ErrorCode::CouponClaimLimit);
            }

            $userCoupon = UserCoupon::query()->create([
                'coupon_id' => $locked->getKey(),
                'store_id' => $locked->store_id,
                'user_id' => $user->getKey(),
                'status' => UserCoupon::STATUS_UNUSED,
                'order_id' => null,
                'used_at' => null,
            ]);

            return $this->presentUserCoupon($userCoupon->load('coupon'));
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function mine(User $user, array $filters): array
    {
        $storeId = (int) $filters['store_id'];
        $store = Store::query()->find($storeId);

        if (! $store instanceof Store) {
            throw new BizException(ErrorCode::StoreUnavailable);
        }

        $query = UserCoupon::query()
            ->where('user_id', $user->getKey())
            ->where('store_id', $storeId)
            ->with('coupon')
            ->orderByDesc('id');
        $status = $filters['status'] ?? 'unused';

        if ($status === 'unused') {
            $query->where('status', UserCoupon::STATUS_UNUSED);
        } elseif ($status === 'used') {
            $query->where('status', UserCoupon::STATUS_USED);
        }

        return [
            'items' => $query->get()
                ->map(fn (mixed $userCoupon): array => $this->presentUserCoupon(
                    Type::as($userCoupon, UserCoupon::class)
                ))
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array{coupon: Coupon, user_coupon: UserCoupon, discount: int}
     */
    public function resolveForOrder(
        User $user,
        int $userCouponId,
        int $storeId,
        int $totalAmount,
    ): array {
        $userCoupon = UserCoupon::query()->whereKey($userCouponId)->lockForUpdate()->first();

        if (
            ! $userCoupon instanceof UserCoupon
            || (int) $userCoupon->user_id !== (int) $user->getKey()
            || (int) $userCoupon->store_id !== $storeId
            || $userCoupon->status !== UserCoupon::STATUS_UNUSED
        ) {
            throw new BizException(ErrorCode::CouponInvalid);
        }

        $coupon = Coupon::query()->whereKey($userCoupon->coupon_id)->lockForUpdate()->first();

        if (
            ! $coupon instanceof Coupon
            || (int) $coupon->store_id !== $storeId
            || ! $coupon->isCurrentlyValid()
        ) {
            throw new BizException(ErrorCode::CouponInvalid);
        }

        if ($totalAmount < $coupon->min_order_amount) {
            throw new BizException(ErrorCode::CouponNotApplicable);
        }

        $discount = min($coupon->amount, max(0, $totalAmount - 1));

        if ($discount <= 0) {
            throw new BizException(ErrorCode::CouponInvalid);
        }

        return [
            'coupon' => $coupon,
            'user_coupon' => $userCoupon,
            'discount' => $discount,
        ];
    }

    public function markUsed(UserCoupon $userCoupon, Order $order): void
    {
        if ($userCoupon->status !== UserCoupon::STATUS_UNUSED) {
            throw new BizException(ErrorCode::CouponInvalid);
        }

        $userCoupon->forceFill([
            'status' => UserCoupon::STATUS_USED,
            'order_id' => $order->getKey(),
            'used_at' => now(),
        ])->save();
    }

    public function restoreForOrder(Order $order): void
    {
        if ($order->user_coupon_id === null) {
            return;
        }

        $userCoupon = UserCoupon::query()->whereKey($order->user_coupon_id)->lockForUpdate()->first();

        if (
            $userCoupon instanceof UserCoupon
            && $userCoupon->status === UserCoupon::STATUS_USED
            && (int) $userCoupon->order_id === (int) $order->getKey()
        ) {
            $userCoupon->forceFill([
                'status' => UserCoupon::STATUS_UNUSED,
                'order_id' => null,
                'used_at' => null,
            ])->save();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function presentCoupon(Coupon $coupon): array
    {
        $issued = $coupon->getAttribute('issued_count');
        $issued = is_numeric($issued) ? (int) $issued : $coupon->userCoupons()->count();
        $remaining = $coupon->total_quantity > 0
            ? max(0, $coupon->total_quantity - $issued)
            : null;

        return [
            ...$this->presentCouponSummary($coupon),
            'store_id' => $coupon->store_id,
            'total_quantity' => $coupon->total_quantity,
            'per_user_limit' => $coupon->per_user_limit,
            'issued_count' => $issued,
            'remaining_count' => $remaining,
            'created_at' => $coupon->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentCouponSummary(Coupon $coupon): array
    {
        return [
            'id' => $coupon->getKey(),
            'name' => $coupon->name,
            'type' => $coupon->type->value,
            'type_label' => $coupon->type->label(),
            'amount' => $coupon->amount,
            'min_order_amount' => $coupon->min_order_amount,
            'starts_at' => $coupon->starts_at?->toIso8601String(),
            'ends_at' => $coupon->ends_at?->toIso8601String(),
            'status' => $coupon->status,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentUserCoupon(UserCoupon $userCoupon): array
    {
        $coupon = $userCoupon->coupon;
        $usable = $userCoupon->status === UserCoupon::STATUS_UNUSED
            && $coupon instanceof Coupon
            && $coupon->isCurrentlyValid();

        return [
            'id' => $userCoupon->getKey(),
            'coupon_id' => $userCoupon->coupon_id,
            'status' => $userCoupon->status,
            'status_label' => $userCoupon->status === UserCoupon::STATUS_UNUSED ? '未使用' : '已使用',
            'order_id' => $userCoupon->order_id,
            'used_at' => $userCoupon->used_at?->toIso8601String(),
            'usable_now' => $usable,
            'coupon' => $coupon instanceof Coupon ? $this->presentCouponSummary($coupon) : null,
        ];
    }

    private function assertDateRange(mixed $startsAt, mixed $endsAt): void
    {
        if ($startsAt === null || $endsAt === null) {
            return;
        }

        $start = $startsAt instanceof Carbon ? $startsAt : Carbon::parse((string) $startsAt);
        $end = $endsAt instanceof Carbon ? $endsAt : Carbon::parse((string) $endsAt);

        if ($end->lt($start)) {
            throw new BizException(ErrorCode::BadRequest, '优惠券结束时间不能早于开始时间');
        }
    }
}
