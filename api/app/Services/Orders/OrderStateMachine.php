<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Enums\ErrorCode;
use App\Enums\OrderStatus;
use App\Exceptions\BizException;
use App\Models\Order;

final class OrderStateMachine
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function transition(Order $order, OrderStatus $to, array $attributes = []): Order
    {
        $from = $order->status;

        if (! $from instanceof OrderStatus || ! $from->canTransitionTo($to)) {
            throw new BizException(ErrorCode::InvalidOrderTransition);
        }

        $affected = Order::query()
            ->whereKey($order->getKey())
            ->where('status', $from->value)
            ->where('version', $order->version)
            ->update([
                ...$attributes,
                'status' => $to->value,
                'version' => $order->version + 1,
                'updated_at' => now(),
            ]);

        if ($affected !== 1) {
            throw new BizException(ErrorCode::InvalidOrderTransition);
        }

        return $order->refresh();
    }
}
