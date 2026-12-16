<?php

declare(strict_types=1);

namespace App\Support;

use LogicException;

final class Type
{
    /**
     * Narrow a Collection::map callback value for PHP language servers that
     * treat Eloquent collection items as stdClass.
     *
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return T
     */
    public static function as(mixed $value, string $class): object
    {
        if (! $value instanceof $class) {
            throw new LogicException("Expected instance of {$class}.");
        }

        return $value;
    }
}
