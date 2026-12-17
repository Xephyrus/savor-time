<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Application Version
    |--------------------------------------------------------------------------
    |
    | The public application version returned by the health endpoint. Keep it
    | in sync with the latest released API milestone.
    |
    */

    'version' => (string) env('APP_VERSION', '0.1.0'),

    'jwt' => [
        'secret' => env('JWT_SECRET'),
        'issuer' => env('APP_URL', 'http://127.0.0.1:8000'),
        'access_ttl_minutes' => (int) env('JWT_ACCESS_TTL_MINUTES', 60),
        'refresh_ttl_days' => (int) env('JWT_REFRESH_TTL_DAYS', 30),
    ],

    'admin_seed' => [
        'email' => env('ADMIN_SEED_EMAIL', 'admin@example.com'),
        'name' => env('ADMIN_SEED_NAME', '管理后台管理员'),
        'password' => env('ADMIN_SEED_PASSWORD'),
        'store_id' => (int) env('ADMIN_SEED_STORE_ID', 1),
    ],

    'menu_cache_seconds' => (int) env('MENU_CACHE_SECONDS', 300),

    'cart' => [
        'ttl_minutes' => (int) env('CART_TTL_MINUTES', 120),
        'max_quantity' => (int) env('CART_MAX_QUANTITY', 99),
    ],

    'order' => [
        'payment_timeout_minutes' => (int) env('ORDER_PAYMENT_TIMEOUT_MINUTES', 15),
        'max_items' => (int) env('ORDER_MAX_ITEMS', 50),
        'max_quantity' => (int) env('ORDER_MAX_QUANTITY', 99),
    ],

    'print' => [
        'driver' => env('PRINT_DRIVER', 'log'),
        'max_retries' => (int) env('PRINT_MAX_RETRIES', 5),
        'base_retry_seconds' => (int) env('PRINT_RETRY_BASE_SECONDS', 30),
        'webhook_url' => env('PRINT_WEBHOOK_URL'),
        'webhook_secret' => env('PRINT_WEBHOOK_SECRET'),
        'webhook_timeout' => (int) env('PRINT_WEBHOOK_TIMEOUT', 10),
    ],

    'points' => [
        'earn_per_yuan' => (int) env('POINTS_EARN_PER_YUAN', 1),
    ],

];
