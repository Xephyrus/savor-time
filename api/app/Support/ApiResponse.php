<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

final class ApiResponse
{
    public static function success(mixed $data = null, string $message = '请求成功', int $status = 200): JsonResponse
    {
        return self::respond(ErrorCode::Success->value, $message, $data, $status);
    }

    public static function error(
        ErrorCode $errorCode,
        ?string $message = null,
        mixed $data = null,
        ?int $status = null,
    ): JsonResponse {
        return self::respond(
            $errorCode->value,
            $message ?? $errorCode->message(),
            $data,
            $status ?? $errorCode->httpStatus(),
        );
    }

    private static function respond(int $code, string $message, mixed $data, int $status): JsonResponse
    {
        $traceId = self::traceId();

        return response()->json([
            'code' => $code,
            'message' => $message,
            'data' => $data,
            'traceId' => $traceId,
        ], $status, ['X-Trace-Id' => $traceId]);
    }

    private static function traceId(): string
    {
        $traceId = Context::get('traceId');

        return is_string($traceId) && $traceId !== '' ? $traceId : (string) Str::uuid();
    }
}
