<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\ErrorCode;
use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

class BizException extends RuntimeException implements ShouldntReport
{
    public function __construct(
        public readonly ErrorCode $errorCode,
        ?string $message = null,
        public readonly mixed $data = null,
    ) {
        parent::__construct($message ?? $errorCode->message());
    }
}
