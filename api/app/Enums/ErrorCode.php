<?php

declare(strict_types=1);

namespace App\Enums;

enum ErrorCode: int
{
    case Success = 0;
    case BadRequest = 40000;
    case Unauthenticated = 40100;
    case Forbidden = 40300;
    case NotFound = 40400;
    case MethodNotAllowed = 40500;
    case ValidationFailed = 42200;
    case TooManyRequests = 42900;
    case InternalError = 50000;

    public function httpStatus(): int
    {
        return match ($this) {
            self::Success => 200,
            self::BadRequest => 400,
            self::Unauthenticated => 401,
            self::Forbidden => 403,
            self::NotFound => 404,
            self::MethodNotAllowed => 405,
            self::ValidationFailed => 422,
            self::TooManyRequests => 429,
            self::InternalError => 500,
        };
    }

    public function message(): string
    {
        return match ($this) {
            self::Success => '请求成功',
            self::BadRequest => '请求参数有误',
            self::Unauthenticated => '请先登录',
            self::Forbidden => '无权访问该资源',
            self::NotFound => '请求的资源不存在',
            self::MethodNotAllowed => '请求方法不被允许',
            self::ValidationFailed => '请求参数校验失败',
            self::TooManyRequests => '请求过于频繁，请稍后重试',
            self::InternalError => '服务暂时不可用，请稍后重试',
        };
    }

    public static function fromHttpStatus(int $status): self
    {
        return match ($status) {
            401 => self::Unauthenticated,
            403 => self::Forbidden,
            404 => self::NotFound,
            405 => self::MethodNotAllowed,
            422 => self::ValidationFailed,
            429 => self::TooManyRequests,
            default => $status >= 500 ? self::InternalError : self::BadRequest,
        };
    }
}
