<?php

declare(strict_types=1);

namespace App\Services\Marketing;

use App\Enums\ErrorCode;
use App\Enums\StorePermission;
use App\Exceptions\BizException;
use App\Models\MemberAccount;
use App\Models\MemberPointTransaction;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Services\Admin\StoreAccessService;
use App\Support\Type;
use Illuminate\Support\Facades\DB;

final class MemberPointService
{
    public function __construct(private readonly StoreAccessService $access) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(User $user, int $storeId): array
    {
        $store = Store::query()->find($storeId);

        if (! $store instanceof Store) {
            throw new BizException(ErrorCode::StoreUnavailable);
        }

        $account = MemberAccount::query()
            ->where('store_id', $storeId)
            ->where('user_id', $user->getKey())
            ->first();
        $transactions = MemberPointTransaction::query()
            ->where('store_id', $storeId)
            ->where('user_id', $user->getKey())
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        return [
            'store_id' => $storeId,
            'points' => $account?->points ?? 0,
            'lifetime_points' => $account?->lifetime_points ?? 0,
            'transactions' => $transactions->map(
                fn (mixed $transaction): array => $this->presentTransaction(
                    Type::as($transaction, MemberPointTransaction::class)
                )
            )->all(),
        ];
    }

    /**
     * @return array{account: ?MemberAccount, points: int, discount: int}
     */
    public function resolveForOrder(
        User $user,
        int $storeId,
        int $requestedPoints,
        int $availableAmount,
    ): array {
        if ($requestedPoints <= 0) {
            return ['account' => null, 'points' => 0, 'discount' => 0];
        }

        $account = $this->lockAccount($storeId, (int) $user->getKey());

        if (! $account instanceof MemberAccount || $account->points < $requestedPoints) {
            throw new BizException(ErrorCode::InsufficientPoints);
        }

        if ($requestedPoints > max(0, $availableAmount - 1)) {
            throw new BizException(ErrorCode::InsufficientPoints);
        }

        return [
            'account' => $account,
            'points' => $requestedPoints,
            'discount' => $requestedPoints,
        ];
    }

    public function redeemForOrder(?MemberAccount $account, int $points, Order $order): void
    {
        if ($points <= 0 || ! $account instanceof MemberAccount) {
            return;
        }

        if ($account->points < $points) {
            throw new BizException(ErrorCode::InsufficientPoints);
        }

        $account->points -= $points;
        $account->save();
        MemberPointTransaction::query()->create([
            'store_id' => $account->store_id,
            'user_id' => $account->user_id,
            'order_id' => $order->getKey(),
            'points' => -$points,
            'type' => MemberPointTransaction::TYPE_REDEEM,
            'remark' => '订单积分抵扣',
        ]);
    }

    public function awardForPaidOrder(Order $order): void
    {
        if ($order->points_earned > 0) {
            return;
        }

        $earned = intdiv(max(0, $order->pay_amount), 100) * max(0, (int) config('savor.points.earn_per_yuan', 1));

        if ($earned <= 0) {
            return;
        }

        $account = $this->lockAccount((int) $order->store_id, (int) $order->user_id, true);

        if (! $account instanceof MemberAccount) {
            return;
        }

        $account->points += $earned;
        $account->lifetime_points += $earned;
        $account->save();
        MemberPointTransaction::query()->create([
            'store_id' => $order->store_id,
            'user_id' => $order->user_id,
            'order_id' => $order->getKey(),
            'points' => $earned,
            'type' => MemberPointTransaction::TYPE_EARN,
            'remark' => '订单支付奖励',
        ]);
        Order::query()->whereKey($order->getKey())->update(['points_earned' => $earned]);
        $order->points_earned = $earned;
    }

    public function restoreUsedForClosedOrder(Order $order): void
    {
        if ($order->points_used <= 0) {
            return;
        }

        $alreadyRestored = MemberPointTransaction::query()
            ->where('order_id', $order->getKey())
            ->whereIn('type', [
                MemberPointTransaction::TYPE_RESTORE,
                MemberPointTransaction::TYPE_REFUND_REVERSAL,
            ])
            ->exists();

        if ($alreadyRestored) {
            return;
        }

        $account = $this->lockAccount((int) $order->store_id, (int) $order->user_id, true);

        if (! $account instanceof MemberAccount) {
            return;
        }

        $account->points += $order->points_used;
        $account->save();
        MemberPointTransaction::query()->create([
            'store_id' => $order->store_id,
            'user_id' => $order->user_id,
            'order_id' => $order->getKey(),
            'points' => $order->points_used,
            'type' => MemberPointTransaction::TYPE_RESTORE,
            'remark' => '订单关闭返还积分',
        ]);
    }

    public function reverseForRefundedOrder(Order $order): void
    {
        if ($order->points_used <= 0 && $order->points_earned <= 0) {
            return;
        }

        $alreadyReversed = MemberPointTransaction::query()
            ->where('order_id', $order->getKey())
            ->whereIn('type', [
                MemberPointTransaction::TYPE_RESTORE,
                MemberPointTransaction::TYPE_REFUND_REVERSAL,
            ])
            ->exists();

        if ($alreadyReversed) {
            return;
        }

        $account = $this->lockAccount((int) $order->store_id, (int) $order->user_id, true);

        if (! $account instanceof MemberAccount) {
            return;
        }

        if ($order->points_used > 0) {
            $account->points += $order->points_used;
            MemberPointTransaction::query()->create([
                'store_id' => $order->store_id,
                'user_id' => $order->user_id,
                'order_id' => $order->getKey(),
                'points' => $order->points_used,
                'type' => MemberPointTransaction::TYPE_RESTORE,
                'remark' => '退款返还积分',
            ]);
        }

        if ($order->points_earned > 0) {
            $account->points -= $order->points_earned;
            $account->lifetime_points = max(0, $account->lifetime_points - $order->points_earned);
            MemberPointTransaction::query()->create([
                'store_id' => $order->store_id,
                'user_id' => $order->user_id,
                'order_id' => $order->getKey(),
                'points' => -$order->points_earned,
                'type' => MemberPointTransaction::TYPE_REFUND_REVERSAL,
                'remark' => '退款冲销支付奖励',
            ]);
        }

        $account->save();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function adjustByStaff(User $staff, array $data): array
    {
        $storeId = (int) $data['store_id'];
        $this->access->authorize($staff, $storeId, StorePermission::MarketingManage);
        $targetUser = User::query()->find((int) $data['user_id']);

        if (! $targetUser instanceof User) {
            throw new BizException(ErrorCode::NotFound);
        }

        $delta = (int) $data['points_delta'];
        $account = DB::transaction(function () use ($storeId, $targetUser, $delta, $data): MemberAccount {
            $account = $this->lockAccount($storeId, (int) $targetUser->getKey(), true);

            if (! $account instanceof MemberAccount || $account->points + $delta < 0) {
                throw new BizException(ErrorCode::InsufficientPoints);
            }

            $account->points += $delta;

            if ($delta > 0) {
                $account->lifetime_points += $delta;
            }

            $account->save();
            MemberPointTransaction::query()->create([
                'store_id' => $storeId,
                'user_id' => $targetUser->getKey(),
                'order_id' => null,
                'points' => $delta,
                'type' => MemberPointTransaction::TYPE_ADMIN_ADJUST,
                'remark' => isset($data['remark']) && trim((string) $data['remark']) !== ''
                    ? trim((string) $data['remark'])
                    : '门店人工调整',
            ]);

            return $account;
        });

        return [
            'store_id' => $storeId,
            'user_id' => $targetUser->getKey(),
            'points' => $account->points,
            'lifetime_points' => $account->lifetime_points,
        ];
    }

    private function lockAccount(int $storeId, int $userId, bool $create = false): ?MemberAccount
    {
        $account = MemberAccount::query()
            ->where('store_id', $storeId)
            ->where('user_id', $userId)
            ->lockForUpdate()
            ->first();

        if (! $account instanceof MemberAccount && $create) {
            $account = MemberAccount::query()->create([
                'store_id' => $storeId,
                'user_id' => $userId,
                'points' => 0,
                'lifetime_points' => 0,
            ]);
        }

        return $account;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentTransaction(MemberPointTransaction $transaction): array
    {
        $labels = [
            MemberPointTransaction::TYPE_EARN => '消费获得积分',
            MemberPointTransaction::TYPE_REDEEM => '下单抵扣积分',
            MemberPointTransaction::TYPE_RESTORE => '订单返还积分',
            MemberPointTransaction::TYPE_REFUND_REVERSAL => '退款冲销积分',
            MemberPointTransaction::TYPE_ADMIN_ADJUST => '门店调整积分',
        ];

        return [
            'id' => $transaction->getKey(),
            'order_id' => $transaction->order_id,
            'points' => $transaction->points,
            'type' => $transaction->type,
            'type_label' => $labels[$transaction->type] ?? '积分变动',
            'remark' => $transaction->remark,
            'created_at' => $transaction->created_at?->toIso8601String(),
        ];
    }
}
