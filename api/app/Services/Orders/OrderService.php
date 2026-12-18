<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Enums\ErrorCode;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\TableStatus;
use App\Exceptions\BizException;
use App\Models\DiningTable;
use App\Models\Dish;
use App\Models\DishSku;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Store;
use App\Models\User;
use App\Services\Cart\CartService;
use App\Services\Marketing\CouponService;
use App\Services\Marketing\MemberPointService;
use App\Services\Marketing\MemberStoredValueService;
use App\Support\Type;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class OrderService
{
    public function __construct(
        private readonly OrderStateMachine $stateMachine,
        private readonly CartService $cart,
        private readonly CouponService $coupons,
        private readonly MemberPointService $points,
        private readonly MemberStoredValueService $storedValue,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function create(User $user, array $data): array
    {
        $store = Store::query()->find((int) $data['store_id']);

        if (! $store instanceof Store || ! $store->isActive()) {
            throw new BizException(ErrorCode::StoreUnavailable);
        }

        $orderType = OrderType::from((int) $data['order_type']);
        $table = null;

        if ($orderType === OrderType::DineIn) {
            $table = $this->resolveTable($store, $data);

            if (! $table instanceof DiningTable) {
                throw new BizException(ErrorCode::TableNotFound);
            }
        }

        $usingCart = ! array_key_exists('items', $data);
        $idempotencyKey = $user->getKey().':'.($table?->getKey() ?? 0).':'.$data['client_token'];

        $result = DB::transaction(
            fn (): array => $this->createWithinTransaction(
                $user,
                $store,
                $table,
                $orderType,
                $data,
                $usingCart,
                $idempotencyKey,
            ),
        );

        if ($usingCart) {
            try {
                $this->cart->clear($user, $store, $table);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function createWithinTransaction(
        User $user,
        Store $store,
        ?DiningTable $table,
        OrderType $orderType,
        array $data,
        bool $usingCart,
        string $idempotencyKey,
    ): array {
        $now = new Carbon;
        $existing = $this->claimOrderCreateIdempotency($idempotencyKey, $now);

        if ($existing !== null) {
            return $existing;
        }

        $requestedItems = $this->requestedItems($user, $store, $table, $data, $usingCart);

        if (count($requestedItems) > (int) config('savor.order.max_items', 50)) {
            throw new BizException(ErrorCode::BadRequest, '购物车商品种类过多');
        }

        $lockedTable = $this->lockDiningTableForCreate($store, $table);
        $built = $this->reserveSkusAndBuildLines($store, $requestedItems, $now);
        $order = $this->persistCreatedOrder(
            $user,
            $store,
            $table,
            $orderType,
            $data,
            $built['lines'],
            $built['total_amount'],
            $now,
        );
        $this->occupyTableForOrder($lockedTable, $order, $now);

        $payload = $this->present($order->fresh(['items']));
        $this->rememberOrderCreateIdempotency($idempotencyKey, $payload);

        return $payload;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function claimOrderCreateIdempotency(string $idempotencyKey, Carbon $now): ?array
    {
        $inserted = DB::table('idempotency_records')->insertOrIgnore([
            'scope' => 'order_create',
            'idem_key' => $idempotencyKey,
            'result' => null,
            'created_at' => $now,
        ]);
        $record = DB::table('idempotency_records')
            ->where('scope', 'order_create')
            ->where('idem_key', $idempotencyKey)
            ->lockForUpdate()
            ->first();

        if ($inserted !== 0) {
            return null;
        }

        $stored = $record?->result;

        if (is_string($stored)) {
            $decoded = json_decode($stored, true);

            if (is_array($decoded)) {
                /** @var array<string, mixed> $decoded */
                return $decoded;
            }
        }

        throw new BizException(ErrorCode::IdempotencyInProgress);
    }

    private function lockDiningTableForCreate(Store $store, ?DiningTable $table): ?DiningTable
    {
        if (! $table instanceof DiningTable) {
            return null;
        }

        $lockedTable = DiningTable::query()
            ->whereKey($table->getKey())
            ->where('store_id', $store->getKey())
            ->lockForUpdate()
            ->first();

        if (! $lockedTable instanceof DiningTable) {
            throw new BizException(ErrorCode::TableNotFound);
        }

        if ($lockedTable->status === TableStatus::NeedsCleaning) {
            throw new BizException(ErrorCode::TableUnavailable);
        }

        if ($lockedTable->current_order_id !== null) {
            throw new BizException(ErrorCode::TableOccupied);
        }

        return $lockedTable;
    }

    /**
     * @param  array<int, array{quantity: int, attrs: array<string, mixed>|null}>  $requestedItems
     * @return array{lines: list<array<string, mixed>>, total_amount: int}
     */
    private function reserveSkusAndBuildLines(Store $store, array $requestedItems, Carbon $now): array
    {
        $skuIds = array_keys($requestedItems);
        sort($skuIds);
        $skus = DishSku::query()
            ->whereIn('id', $skuIds)
            ->orderBy('id')
            ->with('dish')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $lines = [];
        $totalAmount = 0;

        foreach ($requestedItems as $skuId => $request) {
            $sku = $skus->get($skuId);
            $quantity = $request['quantity'];

            if (
                ! $sku instanceof DishSku
                || ! $sku->dish instanceof Dish
                || $sku->store_id !== $store->getKey()
                || $sku->status !== 1
                || $sku->sold_out !== 0
                || $sku->dish->store_id !== $store->getKey()
                || $sku->dish->status !== 1
            ) {
                throw new BizException(ErrorCode::SkuUnavailable);
            }

            if ($sku->stock >= 0) {
                if ($sku->stock < $quantity) {
                    throw new BizException(ErrorCode::OutOfStock);
                }

                $affected = DishSku::query()
                    ->whereKey($sku->getKey())
                    ->where('stock', '>=', $quantity)
                    ->where('sold_out', 0)
                    ->update([
                        'stock' => DB::raw('stock - '.(int) $quantity),
                        'version' => DB::raw('version + 1'),
                        'updated_at' => $now,
                    ]);

                if ($affected !== 1) {
                    throw new BizException(ErrorCode::OutOfStock);
                }
            }

            $amount = $sku->price * $quantity;
            $totalAmount += $amount;
            $lines[] = [
                'dish_id' => $sku->dish_id,
                'sku_id' => $sku->getKey(),
                'dish_name' => $sku->dish->name,
                'spec_name' => $sku->spec_name,
                'unit_price' => $sku->price,
                'quantity' => $quantity,
                'amount' => $amount,
                'attrs' => $request['attrs'],
            ];
        }

        return [
            'lines' => $lines,
            'total_amount' => $totalAmount,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    private function persistCreatedOrder(
        User $user,
        Store $store,
        ?DiningTable $table,
        OrderType $orderType,
        array $data,
        array $lines,
        int $totalAmount,
        Carbon $now,
    ): Order {
        $couponResult = null;

        if (isset($data['user_coupon_id'])) {
            $couponResult = $this->coupons->resolveForOrder(
                $user,
                (int) $data['user_coupon_id'],
                (int) $store->getKey(),
                $totalAmount,
            );
        }

        $couponDiscount = $couponResult['discount'] ?? 0;
        $amountAfterCoupon = $totalAmount - $couponDiscount;
        $pointsResult = $this->points->resolveForOrder(
            $user,
            (int) $store->getKey(),
            (int) ($data['points_to_use'] ?? 0),
            $amountAfterCoupon,
        );
        $pointsUsed = $pointsResult['points'];
        $amountAfterPoints = $amountAfterCoupon - $pointsUsed;
        $storedValueResult = $this->storedValue->resolveForOrder(
            $user,
            (int) $store->getKey(),
            (int) ($data['stored_value_to_use'] ?? 0),
            $amountAfterPoints,
        );
        $storedValueUsed = $storedValueResult['amount'];
        $discountAmount = $couponDiscount + $pointsUsed + $storedValueUsed;
        $expiresAt = $now->copy()->addMinutes(max(1, (int) config('savor.order.payment_timeout_minutes', 15)));
        $order = Order::query()->create([
            'order_no' => $this->generateOrderNo(),
            'pickup_code' => $this->generatePickupCode(),
            'store_id' => $store->getKey(),
            'table_id' => $table?->getKey(),
            'table_no' => $table?->table_no,
            'user_id' => $user->getKey(),
            'order_type' => $orderType,
            'status' => OrderStatus::WaitPay,
            'total_amount' => $totalAmount,
            'discount_amount' => $discountAmount,
            'pay_amount' => $totalAmount - $discountAmount,
            'paid_amount' => 0,
            'refund_amount' => 0,
            'coupon_id' => $couponResult !== null ? $couponResult['coupon']->getKey() : null,
            'user_coupon_id' => $couponResult !== null ? $couponResult['user_coupon']->getKey() : null,
            'points_used' => $pointsUsed,
            'points_earned' => 0,
            'stored_value_used' => $storedValueUsed,
            'remark' => $data['remark'] ?? null,
            'tableware_count' => (int) ($data['tableware_count'] ?? 0),
            'dining_count' => (int) ($data['dining_count'] ?? 1),
            'expire_at' => $expiresAt,
        ]);

        if ($couponResult !== null) {
            $this->coupons->markUsed($couponResult['user_coupon'], $order);
        }

        if ($pointsUsed > 0) {
            $this->points->redeemForOrder($pointsResult['account'], $pointsUsed, $order);
        }

        if ($storedValueUsed > 0) {
            $this->storedValue->redeemForOrder($storedValueResult['account'], $storedValueUsed, $order);
        }

        foreach ($lines as $line) {
            $order->items()->create([
                ...$line,
                'store_id' => $store->getKey(),
                'created_at' => $now,
            ]);
        }

        return $order;
    }

    private function occupyTableForOrder(?DiningTable $lockedTable, Order $order, Carbon $now): void
    {
        if (! $lockedTable instanceof DiningTable) {
            return;
        }

        $affected = DiningTable::query()
            ->whereKey($lockedTable->getKey())
            ->whereNull('current_order_id')
            ->whereIn('status', [TableStatus::Free->value, TableStatus::Occupied->value])
            ->update([
                'status' => TableStatus::Occupied->value,
                'current_order_id' => $order->getKey(),
                'version' => DB::raw('version + 1'),
                'updated_at' => $now,
            ]);

        if ($affected !== 1) {
            throw new BizException(ErrorCode::TableOccupied);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function rememberOrderCreateIdempotency(string $idempotencyKey, array $payload): void
    {
        DB::table('idempotency_records')
            ->where('scope', 'order_create')
            ->where('idem_key', $idempotencyKey)
            ->update([
                'result' => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function list(User $user, array $filters = []): array
    {
        $scope = $filters['scope'] ?? 'all';
        $perPage = max(1, min(50, (int) ($filters['per_page'] ?? 15)));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $query = Order::query()
            ->whereBelongsTo($user)
            ->with('items')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($scope === 'active') {
            $query->whereIn('status', OrderStatus::activeValues());
        } elseif ($scope === 'history') {
            $query->whereIn('status', OrderStatus::historyValues());
        }

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        /** @var list<Order> $orders */
        $orders = $paginator->items();

        return [
            'items' => array_map(fn (Order $order): array => $this->present($order), $orders),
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
        return $this->present($this->findForUser($user, $orderNo));
    }

    /**
     * @return array<string, mixed>
     */
    public function reorder(User $user, string $orderNo, ?int $tableId): array
    {
        $order = Order::query()
            ->where('order_no', $orderNo)
            ->where('user_id', $user->getKey())
            ->with('items')
            ->first();

        if (! $order instanceof Order) {
            throw new BizException(ErrorCode::NotFound);
        }

        $store = Store::query()->find($order->store_id);

        if (! $store instanceof Store || ! $store->isActive()) {
            throw new BizException(ErrorCode::StoreUnavailable);
        }

        $table = null;

        if ($tableId !== null) {
            $table = DiningTable::query()
                ->whereKey($tableId)
                ->where('store_id', $store->getKey())
                ->first();

            if (! $table instanceof DiningTable) {
                throw new BizException(ErrorCode::TableNotFound);
            }
        }

        $existing = $this->cart->quantities($user, $store, $table);
        $wanted = [];
        $maxQuantity = max(1, (int) config('savor.cart.max_quantity', 99));

        foreach ($order->items as $item) {
            $skuId = (int) $item->sku_id;
            $quantity = ($existing[(string) $skuId] ?? 0) + (int) $item->quantity;

            if ($quantity > $maxQuantity) {
                throw new BizException(ErrorCode::BadRequest, '购物车菜品数量超过上限');
            }

            $wanted[$skuId] = $quantity;
        }

        $skus = DishSku::query()
            ->with('dish')
            ->whereIn('id', array_keys($wanted))
            ->get()
            ->keyBy('id');

        foreach ($wanted as $skuId => $quantity) {
            $sku = $skus->get($skuId);

            if (
                ! $sku instanceof DishSku
                || ! $sku->dish instanceof Dish
                || $sku->store_id !== $store->getKey()
                || $sku->status !== 1
                || $sku->sold_out !== 0
                || $sku->dish->store_id !== $store->getKey()
                || $sku->dish->status !== 1
            ) {
                throw new BizException(ErrorCode::SkuUnavailable);
            }

            if ($sku->stock >= 0 && $quantity > $sku->stock) {
                throw new BizException(ErrorCode::OutOfStock);
            }
        }

        foreach ($wanted as $skuId => $quantity) {
            $sku = $skus->get($skuId);

            if ($sku instanceof DishSku) {
                $this->cart->putItem($user, $store, $table, $sku, $quantity);
            }
        }

        return $this->cart->summary($user, $store, $table);
    }

    /**
     * @return array<string, mixed>
     */
    public function cancel(User $user, string $orderNo): array
    {
        return DB::transaction(function () use ($user, $orderNo): array {
            $order = Order::query()
                ->where('order_no', $orderNo)
                ->where('user_id', $user->getKey())
                ->lockForUpdate()
                ->first();

            if (! $order instanceof Order) {
                throw new BizException(ErrorCode::NotFound);
            }

            if ($order->status !== OrderStatus::WaitPay) {
                throw new BizException(ErrorCode::OrderCannotCancel);
            }

            $order = $this->stateMachine->transition($order, OrderStatus::Closed);
            $this->releaseReservedResources($order);

            return $this->present($order->fresh(['items']));
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function present(Order $order): array
    {
        $order->loadMissing('items');

        return [
            'order_no' => $order->order_no,
            'pickup_code' => $order->pickup_code,
            'user_coupon_id' => $order->user_coupon_id,
            'points_used' => $order->points_used,
            'points_earned' => $order->points_earned,
            'stored_value_used' => $order->stored_value_used,
            'store_id' => $order->store_id,
            'table_id' => $order->table_id,
            'table_no' => $order->table_no,
            'order_type' => $order->order_type?->value,
            'order_type_label' => $order->order_type?->label(),
            'status' => $order->status?->value,
            'status_label' => $order->status?->label(),
            'total_amount' => $order->total_amount,
            'discount_amount' => $order->discount_amount,
            'pay_amount' => $order->pay_amount,
            'paid_amount' => $order->paid_amount,
            'refund_amount' => $order->refund_amount,
            'remark' => $order->remark,
            'tableware_count' => $order->tableware_count,
            'dining_count' => $order->dining_count,
            'expire_at' => $order->expire_at?->toIso8601String(),
            'paid_at' => $order->paid_at?->toIso8601String(),
            'completed_at' => $order->completed_at?->toIso8601String(),
            'created_at' => $order->created_at?->toIso8601String(),
            'version' => $order->version,
            'items' => $order->items->map(static function (mixed $item): array {
                $item = Type::as($item, OrderItem::class);

                return [
                    'id' => $item->getKey(),
                    'dish_id' => $item->dish_id,
                    'sku_id' => $item->sku_id,
                    'dish_name' => $item->dish_name,
                    'spec_name' => $item->spec_name,
                    'unit_price' => $item->unit_price,
                    'quantity' => $item->quantity,
                    'amount' => $item->amount,
                    'attrs' => $item->attrs,
                ];
            })->all(),
        ];
    }

    private function findForUser(User $user, string $orderNo): Order
    {
        $order = Order::query()
            ->where('order_no', $orderNo)
            ->where('user_id', $user->getKey())
            ->with('items')
            ->first();

        if (! $order instanceof Order) {
            throw new BizException(ErrorCode::NotFound);
        }

        return $order;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, array{quantity: int, attrs: array<string, mixed>|null}>
     */
    private function requestedItems(
        User $user,
        Store $store,
        ?DiningTable $table,
        array $data,
        bool $usingCart,
    ): array {
        $result = [];

        if ($usingCart) {
            foreach ($this->cart->quantities($user, $store, $table) as $skuId => $quantity) {
                $result[(int) $skuId] = ['quantity' => $quantity, 'attrs' => null];
            }
        } else {
            foreach ($data['items'] as $item) {
                $result[(int) $item['sku_id']] = [
                    'quantity' => (int) $item['quantity'],
                    'attrs' => isset($item['attrs']) && $item['attrs'] !== [] ? $item['attrs'] : null,
                ];
            }
        }

        if ($result === []) {
            throw new BizException(ErrorCode::CartEmpty);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveTable(Store $store, array $data): ?DiningTable
    {
        $table = null;

        if (! empty($data['table_id'])) {
            $table = DiningTable::query()
                ->whereKey((int) $data['table_id'])
                ->where('store_id', $store->getKey())
                ->first();
        } elseif (! empty($data['table_token'])) {
            $table = DiningTable::query()
                ->where('qr_token', $data['table_token'])
                ->where('store_id', $store->getKey())
                ->first();
        }

        if (! $table instanceof DiningTable) {
            throw new BizException(ErrorCode::TableNotFound);
        }

        if (! empty($data['table_token']) && ! hash_equals($table->qr_token, (string) $data['table_token'])) {
            throw new BizException(ErrorCode::TableNotFound);
        }

        return $table;
    }

    public function releaseReservedResources(Order $order): void
    {
        /** @var array<int, int> $quantities */
        $quantities = [];

        foreach (OrderItem::query()->where('order_id', $order->getKey())->get() as $item) {
            $quantities[(int) $item->sku_id] = ($quantities[(int) $item->sku_id] ?? 0) + (int) $item->quantity;
        }

        $skuIds = array_keys($quantities);
        sort($skuIds);

        if ($skuIds !== []) {
            $skus = DishSku::query()
                ->whereIn('id', $skuIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($quantities as $skuId => $quantity) {
                $sku = $skus->get($skuId);

                if ($sku instanceof DishSku && $sku->stock >= 0) {
                    DishSku::query()
                        ->whereKey($sku->getKey())
                        ->update([
                            'stock' => DB::raw('stock + '.(int) $quantity),
                            'version' => DB::raw('version + 1'),
                            'updated_at' => now(),
                        ]);
                }
            }
        }

        $this->coupons->restoreForOrder($order);
        $this->points->restoreUsedForClosedOrder($order);
        $this->storedValue->restoreUsedForClosedOrder($order);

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
            && (int) $table->current_order_id === (int) $order->getKey()
        ) {
            $table->status = TableStatus::Free;
            $table->current_order_id = null;
            $table->version++;
            $table->save();
        }
    }

    private function generateOrderNo(): string
    {
        return 'SO'.now()->format('YmdHis').strtoupper(Str::random(6));
    }

    private function generatePickupCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $code = '';

            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }

            if (! Order::query()->where('pickup_code', $code)->exists()) {
                return $code;
            }
        }

        throw new RuntimeException('Unable to generate a unique pickup code.');
    }
}
