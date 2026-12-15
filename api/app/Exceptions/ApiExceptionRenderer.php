<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\ErrorCode;
use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

final class ApiExceptionRenderer
{
    public function __invoke(Throwable $exception, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        if ($exception instanceof BizException) {
            return ApiResponse::error($exception->errorCode, $exception->getMessage(), $exception->data);
        }

        if ($exception instanceof ValidationException) {
            return ApiResponse::error(
                ErrorCode::ValidationFailed,
                $exception->getMessage(),
                ['errors' => $exception->errors()],
            );
        }

        if ($exception instanceof AuthenticationException) {
            return ApiResponse::error(ErrorCode::Unauthenticated);
        }

        if ($exception instanceof AuthorizationException) {
            return ApiResponse::error(ErrorCode::Forbidden);
        }

        if ($exception instanceof ModelNotFoundException || $exception instanceof NotFoundHttpException) {
            return ApiResponse::error(ErrorCode::NotFound);
        }

        if ($exception instanceof MethodNotAllowedHttpException) {
            return ApiResponse::error(ErrorCode::MethodNotAllowed);
        }

        if ($exception instanceof ThrottleRequestsException) {
            return ApiResponse::error(ErrorCode::TooManyRequests);
        }

        if ($exception instanceof HttpExceptionInterface) {
            $status = $exception->getStatusCode();

            return ApiResponse::error(ErrorCode::fromHttpStatus($status), null, null, $status);
        }

        return ApiResponse::error(ErrorCode::InternalError);
    }
}
