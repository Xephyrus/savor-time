<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return ApiResponse::success([
            'status' => 'ok',
            'service' => 'savor-time-api',
            'version' => (string) config('savor.version'),
            'timestamp' => now()->toIso8601String(),
        ], '服务运行正常');
    }
}
