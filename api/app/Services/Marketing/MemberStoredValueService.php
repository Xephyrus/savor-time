<?php

declare(strict_types=1);

namespace App\Services\Marketing;

use App\Enums\ErrorCode;
use App\Enums\StorePermission;
use App\Exceptions\BizException;
use App\Models\MemberAccount;
use App\Models\MemberStoredValueTransaction;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Services\Admin\StoreAccessService;
use App\Support\Type;
use Illuminate\Support\Facades\DB;

final class MemberStoredValueService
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

        $account = $this->lockAccount($storeId, (int) $user->getKey());
        $transactions = MemberStoredValueTransaction::query()
            ->where('store_id', $storeId)
            ->where('user_id', $user->getKey())
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        return [
            'store_id' => $storeId,
            'balance' => $account?->stored_value_balance ?? 0,
            'lifetime_received' => $account?->lifetime_stored_value ?? 0,
            'transactions' => $transactions->map(
                fn (mixed $transaction): array => $this->presentTransaction(
                    Type::as($transaction, MemberStoredValueTransaction::class),
                ),
            )->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function members(User $staff, array $data): array
    {
        $storeId = (int) $data['store_id'];
        $this->access->authorize($staff, $storeId, StorePermission::MarketingManage);
        $perPage = max(1, min(50, (int) ($data['per_page'] ?? 20)));
        $keyword = trim((string) ($data['keyword'] ?? ''));
        $query = MemberAccount::query()
            ->where('store_id', $storeId)
            ->with('user')
            ->orderByDesc('updated_at')
            ->orderByDesc('id');

        if ($keyword !== '') {
            $query->whereHas('user', static function ($userQuery) use ($keyword): void {
                $like = '%'.$keyword.'%';
                $userQuery->where('nickname', 'like', $like)
                    ->orWhere('name', 'like', $like)
                    ->orWhere('phone', 'like', $like);
            });
        }

        $paginator = $query->paginate($perPage);

        return [
            'items' => $paginator->getCollection()
                ->map(fn (mixed $account): array => $this->presentMember(
                    Type::as($account, MemberAccount::class),
                ))
                ->values()
                ->all(),
            'total' => $paginator->total(),
            'page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
        ];
    }

    /**
     * @return array{account: ?MemberAccount, amount: int, discount: int}
     */
    public function resolveForOrder(
        User $user,
        int $storeId,
        int $requestedAmount,
        int $availableAmount,
    ): array {
        if ($requestedAmount <= 0) {
            return ['account' => null, 'amount' => 0, 'discount' => 0];
        }

        $account = $this->lockAccount($storeId, (int) $user->getKey());

        if (! $account instanceof MemberAccount || $account->stored_value_balance < $requestedAmount) {
            throw new BizException(ErrorCode::InsufficientStoredValue);
        }

        if ($requestedAmount > max(0, $availableAmount - 1)) {
            throw new BizException(ErrorCode::InsufficientStoredValue);
        }

        return [
            'account' => $account,
            'amount' => $requestedAmount,
            'discount' => $requestedAmount,
        ];
    }

    public function redeemForOrder(?MemberAccount $account, int $amount, Order $order): void
    {
        if ($amount <= 0 || ! $account instanceof MemberAccount) {
            return;
        }

        if ($account->stored_value_balance < $amount) {
            throw new BizException(ErrorCode::InsufficientStoredValue);
        }

        $account->stored_value_balance -= $amount;
        $account->save();
        MemberStoredValueTransaction::query()->create([
            'store_id' => $account->store_id,
            'user_id' => $account->user_id,
            'order_id' => $order->getKey(),
            'amount' => -$amount,
            'type' => MemberStoredValueTransaction::TYPE_REDEEM,
            'remark' => '订单储值抵扣',
        ]);
    }

    public function restoreUsedForClosedOrder(Order $order): void
    {
        $this->restoreUsedForOrder($order, '订单关闭返还储值');
    }

    public function restoreForRefundedOrder(Order $order): void
    {
        $this->restoreUsedForOrder($order, '退款返还储值');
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

        $delta = (int) $data['amount_delta'];
        $account = DB::transaction(function () use ($storeId, $targetUser, $delta, $data): MemberAccount {
            $account = $this->lockAccount($storeId, (int) $targetUser->getKey(), true);

            if (! $account instanceof MemberAccount || $account->stored_value_balance + $delta < 0) {
                throw new BizException(ErrorCode::InsufficientStoredValue);
            }

            $account->stored_value_balance += $delta;

            if ($delta > 0) {
                $account->lifetime_stored_value += $delta;
            }

            $account->save();
            MemberStoredValueTransaction::query()->create([
                'store_id' => $storeId,
                'user_id' => $targetUser->getKey(),
                'order_id' => null,
                'amount' => $delta,
                'type' => MemberStoredValueTransaction::TYPE_ADMIN_ADJUST,
                'remark' => isset($data['remark']) && trim((string) $data['remark']) !== ''
                    ? trim((string) $data['remark'])
                    : '门店人工调整储值',
            ]);

            return $account;
        });

        return [
            'store_id' => $storeId,
            'user_id' => $targetUser->getKey(),
            'balance' => $account->stored_value_balance,
            'lifetime_received' => $account->lifetime_stored_value,
        ];
    }

    private function restoreUsedForOrder(Order $order, string $remark): void
    {
        if ($order->stored_value_used <= 0) {
            return;
        }

        $alreadyRestored = MemberStoredValueTransaction::query()
            ->where('order_id', $order->getKey())
            ->where('type', MemberStoredValueTransaction::TYPE_RESTORE)
            ->exists();

        if ($alreadyRestored) {
            return;
        }

        $account = $this->lockAccount((int) $order->store_id, (int) $order->user_id, true);

        if (! $account instanceof MemberAccount) {
            return;
        }

        $account->stored_value_balance += $order->stored_value_used;
        $account->save();
        MemberStoredValueTransaction::query()->create([
            'store_id' => $order->store_id,
            'user_id' => $order->user_id,
            'order_id' => $order->getKey(),
            'amount' => $order->stored_value_used,
            'type' => MemberStoredValueTransaction::TYPE_RESTORE,
            'remark' => $remark,
        ]);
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
                'stored_value_balance' => 0,
                'lifetime_stored_value' => 0,
            ]);
        }

        return $account;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentMember(MemberAccount $account): array
    {
        return [
            'user_id' => $account->user_id,
            'name' => $account->user?->name,
            'nickname' => $account->user?->nickname,
            'phone' => $account->user?->phone,
            'avatar_url' => $account->user?->avatar_url,
            'points' => $account->points,
            'lifetime_points' => $account->lifetime_points,
            'stored_value_balance' => $account->stored_value_balance,
            'lifetime_stored_value' => $account->lifetime_stored_value,
            'updated_at' => $account->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentTransaction(MemberStoredValueTransaction $transaction): array
    {
        $labels = [
            MemberStoredValueTransaction::TYPE_RECHARGE => '充值',
            MemberStoredValueTransaction::TYPE_REDEEM => '订单储值抵扣',
            MemberStoredValueTransaction::TYPE_RESTORE => '订单返还储值',
            MemberStoredValueTransaction::TYPE_ADMIN_ADJUST => '门店调整储值',
        ];

        return [
            'id' => $transaction->getKey(),
            'order_id' => $transaction->order_id,
            'amount' => $transaction->amount,
            'type' => $transaction->type,
            'type_label' => $labels[$transaction->type] ?? '储值变动',
            'remark' => $transaction->remark,
            'created_at' => $transaction->created_at?->toIso8601String(),
        ];
    }
}
