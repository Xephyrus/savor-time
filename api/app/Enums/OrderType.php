<?php

declare(strict_types=1);

namespace App\Enums;

enum OrderType: int
{
    case DineIn = 1;
    case Pickup = 2;

    public function label(): string
    {
        return match ($this) {
            self::DineIn => '堂食',
            self::Pickup => '自提',
        };
    }
}
