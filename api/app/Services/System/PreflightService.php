<?php

declare(strict_types=1);

namespace App\Services\System;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

final class PreflightService
{
    /**
     * @return array{checks: list<array{name: string, status: string, message: string}>, passed: int, warnings: int, failed: int, ok: bool}
     */
    public function run(bool $strict = false): array
    {
        $checks = [
            $this->checkAppKey(),
            $this->checkJwtSecret(),
            $this->checkEnvironment(),
            $this->checkDatabase(),
            $this->checkMigrations(),
            $this->checkCache(),
            $this->checkWechatLogin(),
            $this->checkWechatPay(),
            $this->checkPrinter(),
            $this->checkStorage(),
        ];
        $passed = count(array_filter($checks, static fn (array $check): bool => $check['status'] === 'ok'));
        $warnings = count(array_filter($checks, static fn (array $check): bool => $check['status'] === 'warn'));
        $failed = count(array_filter($checks, static fn (array $check): bool => $check['status'] === 'fail'));

        return [
            'checks' => $checks,
            'passed' => $passed,
            'warnings' => $warnings,
            'failed' => $failed,
            'ok' => $failed === 0 && (! $strict || $warnings === 0),
        ];
    }

    /**
     * @return array{name: string, status: string, message: string}
     */
    private function checkAppKey(): array
    {
        $key = config('app.key');

        return is_string($key) && $key !== ''
            ? $this->check('APP_KEY', 'ok', '已配置')
            : $this->check('APP_KEY', 'fail', 'APP_KEY 未配置');
    }

    /**
     * @return array{name: string, status: string, message: string}
     */
    private function checkJwtSecret(): array
    {
        $secret = config('savor.jwt.secret');

        if (! is_string($secret) || $secret === '') {
            return $this->check('JWT_SECRET', 'fail', 'JWT_SECRET 未配置');
        }

        if ($secret === config('app.key')) {
            return $this->check('JWT_SECRET', 'fail', 'JWT_SECRET 不能与 APP_KEY 相同');
        }

        return $this->check('JWT_SECRET', 'ok', '独立密钥已配置');
    }

    /**
     * @return array{name: string, status: string, message: string}
     */
    private function checkEnvironment(): array
    {
        $environment = (string) config('app.env', 'production');
        $debug = (bool) config('app.debug');

        if ($environment === 'production' && $debug) {
            return $this->check('运行环境', 'fail', '生产环境必须设置 APP_DEBUG=false');
        }

        if ($environment !== 'production') {
            return $this->check('运行环境', 'warn', "当前 APP_ENV={$environment}，生产部署请使用 production");
        }

        return $this->check('运行环境', 'ok', 'production 且调试关闭');
    }

    /**
     * @return array{name: string, status: string, message: string}
     */
    private function checkDatabase(): array
    {
        try {
            $connection = DB::connection();
            $connection->getPdo();
            $driver = $connection->getDriverName();

            return $driver === 'mysql'
                ? $this->check('数据库', 'ok', "连接正常，驱动 {$driver}")
                : $this->check('数据库', 'warn', "当前驱动为 {$driver}，生产环境建议使用受支持的 MySQL");
        } catch (Throwable) {
            return $this->check('数据库', 'fail', '数据库连接失败');
        }
    }

    /**
     * @return array{name: string, status: string, message: string}
     */
    private function checkMigrations(): array
    {
        try {
            $migrator = app('migrator');

            if (! $migrator->repositoryExists()) {
                return $this->check('数据库迁移', 'fail', '迁移记录表不存在，请先执行 migrate');
            }

            $files = array_keys($migrator->getMigrationFiles([database_path('migrations')]));
            $pending = array_values(array_diff($files, $migrator->getRepository()->getRan()));

            return $pending === []
                ? $this->check('数据库迁移', 'ok', '全部迁移已执行')
                : $this->check('数据库迁移', 'fail', '存在未执行迁移：'.implode(', ', $pending));
        } catch (Throwable) {
            return $this->check('数据库迁移', 'fail', '无法检查迁移状态');
        }
    }

    /**
     * @return array{name: string, status: string, message: string}
     */
    private function checkCache(): array
    {
        $key = 'preflight:'.bin2hex(random_bytes(4));

        try {
            Cache::put($key, 'ok', 10);
            $value = Cache::get($key);
            Cache::forget($key);

            return $value === 'ok'
                ? $this->check('缓存', 'ok', '读写正常，驱动 '.config('cache.default'))
                : $this->check('缓存', 'fail', '缓存写入后无法读取');
        } catch (Throwable) {
            return $this->check('缓存', 'fail', '缓存连接或读写失败');
        }
    }

    /**
     * @return array{name: string, status: string, message: string}
     */
    private function checkWechatLogin(): array
    {
        if ((bool) config('services.wechat.mini_mock')) {
            return app()->environment('production')
                ? $this->check('微信登录', 'fail', 'WECHAT_MINI_MOCK 已开启，模拟登录仅用于本地联调，生产必须关闭')
                : $this->check('微信登录', 'warn', 'WECHAT_MINI_MOCK 已开启，模拟登录仅用于本地联调');
        }

        $appId = config('services.wechat.mini_app_id');
        $secret = config('services.wechat.mini_app_secret');

        if (! is_string($appId) || $appId === '' || ! is_string($secret) || $secret === '') {
            return $this->check('微信登录', 'warn', '未配置，微信小程序登录不可用');
        }

        return $this->check('微信登录', 'ok', '基础配置已填写');
    }

    /**
     * @return array{name: string, status: string, message: string}
     */
    private function checkWechatPay(): array
    {
        $pay = config('services.wechat.pay');
        $appId = config('services.wechat.mini_app_id');
        $pay = is_array($pay) ? $pay : [];
        $required = [
            'mch_id',
            'serial_no',
            'private_key_path',
            'api_v3_key',
            'platform_certificate_path',
            'notify_url',
        ];
        $missing = array_values(array_filter($required, static function (string $key) use ($pay): bool {
            $value = $pay[$key] ?? null;

            return ! is_string($value) || $value === '';
        }));

        if (! is_string($appId) || $appId === '') {
            $missing[] = 'mini_app_id';
        }

        if ($missing !== []) {
            return $this->check('微信支付', 'warn', '配置不完整，缺少：'.implode(', ', $missing));
        }

        if (strlen((string) $pay['api_v3_key']) !== 32) {
            return $this->check('微信支付', 'fail', 'APIv3 密钥长度必须为 32 位');
        }

        foreach (['private_key_path', 'platform_certificate_path'] as $pathKey) {
            $path = $this->resolvePath((string) $pay[$pathKey]);

            if (! is_file($path) || ! is_readable($path)) {
                return $this->check('微信支付', 'fail', "{$pathKey} 指向的文件不存在或不可读");
            }
        }

        if (! str_starts_with((string) $pay['notify_url'], 'https://')) {
            return $this->check('微信支付', 'fail', 'notify_url 必须是公网 HTTPS 地址');
        }

        return $this->check('微信支付', 'ok', '商户配置与证书路径有效');
    }

    /**
     * @return array{name: string, status: string, message: string}
     */
    private function checkPrinter(): array
    {
        $driver = (string) config('savor.print.driver', 'log');

        if ($driver === 'log') {
            return $this->check('打印驱动', 'warn', 'PRINT_DRIVER=log 仅模拟打印，不会出真实小票');
        }

        if ($driver === 'http') {
            $url = config('savor.print.webhook_url');

            if (! is_string($url) || ! (str_starts_with($url, 'https://') || str_starts_with($url, 'http://'))) {
                return $this->check('打印驱动', 'fail', 'PRINT_DRIVER=http 需要配置有效的 PRINT_WEBHOOK_URL');
            }

            $secret = config('savor.print.webhook_secret');

            if (! is_string($secret) || $secret === '') {
                return $this->check('打印驱动', 'warn', '打印 Webhook 未配置签名密钥');
            }

            return $this->check('打印驱动', 'ok', 'HTTP 打印 Webhook 已配置');
        }

        return $this->check('打印驱动', 'ok', "已配置驱动 {$driver}");
    }

    /**
     * @return array{name: string, status: string, message: string}
     */
    private function checkStorage(): array
    {
        $paths = [
            'storage/framework' => storage_path('framework'),
            'storage/logs' => storage_path('logs'),
            'bootstrap/cache' => base_path('bootstrap/cache'),
        ];
        $unwritable = [];

        foreach ($paths as $label => $path) {
            if (! is_dir($path) || ! is_writable($path)) {
                $unwritable[] = $label;
            }
        }

        return $unwritable === []
            ? $this->check('目录权限', 'ok', '运行时目录可写')
            : $this->check('目录权限', 'fail', '以下目录不可写：'.implode(', ', $unwritable));
    }

    private function resolvePath(string $path): string
    {
        return str_starts_with($path, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1
            ? $path
            : base_path($path);
    }

    /**
     * @return array{name: string, status: string, message: string}
     */
    private function check(string $name, string $status, string $message): array
    {
        return ['name' => $name, 'status' => $status, 'message' => $message];
    }
}
