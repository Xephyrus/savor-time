<?php

declare(strict_types=1);

namespace App\Enums;

enum CouponType: int
{
    case Fixed = 1;

    public function label(): string
    {
        return match ($this) {
            self::Fixed => '满减券',
        };
    }
}
