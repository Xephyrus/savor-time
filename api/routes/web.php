<?php

declare(strict_types=1);

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;

Route::get('/', function (): JsonResponse {
    return ApiResponse::success([
        'name' => (string) config('app.name'),
        'version' => (string) config('savor.version'),
        'health' => '/api/health',
    ], 'SavorTime API');
});
