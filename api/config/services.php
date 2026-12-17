<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'wechat' => [
        'mini_app_id' => env('WECHAT_MINI_APP_ID'),
        'mini_app_secret' => env('WECHAT_MINI_APP_SECRET'),
        // 本地/模拟器未配置 AppSecret 时可开启；生产环境必须为 false。
        'mini_mock' => (bool) env('WECHAT_MINI_MOCK', false),
        'pay' => [
            'mch_id' => env('WECHAT_PAY_MCH_ID'),
            'sub_mch_id' => env('WECHAT_PAY_SUB_MCH_ID'),
            'serial_no' => env('WECHAT_PAY_SERIAL_NO'),
            'private_key_path' => env('WECHAT_PAY_PRIVATE_KEY_PATH'),
            'api_v3_key' => env('WECHAT_PAY_API_V3_KEY'),
            'platform_certificate_path' => env('WECHAT_PAY_PLATFORM_CERT_PATH'),
            'notify_url' => env('WECHAT_PAY_NOTIFY_URL'),
            'api_base' => env('WECHAT_PAY_API_BASE', 'https://api.mch.weixin.qq.com'),
            'notify_tolerance_seconds' => (int) env('WECHAT_PAY_NOTIFY_TOLERANCE_SECONDS', 300),
        ],
    ],

];
