<?php

declare(strict_types=1);

namespace App\Enums;

enum TableStatus: int
{
    case Free = 0;
    case Occupied = 1;
    case NeedsCleaning = 2;

    public function label(): string
    {
        return match ($this) {
            self::Free => '空闲',
            self::Occupied => '占用',
            self::NeedsCleaning => '待清台',
        };
    }
}
