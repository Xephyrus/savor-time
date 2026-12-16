<?php

declare(strict_types=1);

namespace App\Enums;

enum OrderStatus: string
{
    case WaitPay = 'WAIT_PAY';
    case Paid = 'PAID';
    case Preparing = 'PREPARING';
    case Ready = 'READY';
    case Completed = 'COMPLETED';
    case Closed = 'CLOSED';
    case Refunding = 'REFUNDING';
    case Refunded = 'REFUNDED';

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::WaitPay => [self::Paid, self::Closed],
            self::Paid => [self::Preparing, self::Refunding],
            self::Preparing => [self::Ready, self::Refunding],
            self::Ready => [self::Completed, self::Refunding],
            self::Refunding => [self::Refunded, self::Paid, self::Preparing, self::Ready],
            self::Completed, self::Closed, self::Refunded => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    public function label(): string
    {
        return match ($this) {
            self::WaitPay => '待支付',
            self::Paid => '待接单',
            self::Preparing => '制作中',
            self::Ready => '待取餐',
            self::Completed => '已完成',
            self::Closed => '已关闭',
            self::Refunding => '退款中',
            self::Refunded => '已退款',
        };
    }

    /**
     * @return list<string>
     */
    public static function activeValues(): array
    {
        return array_map(
            static fn (self $status): string => $status->value,
            [self::WaitPay, self::Paid, self::Preparing, self::Ready, self::Refunding],
        );
    }

    /**
     * @return list<string>
     */
    public static function historyValues(): array
    {
        return array_map(
            static fn (self $status): string => $status->value,
            [self::Completed, self::Closed, self::Refunded],
        );
    }
}
