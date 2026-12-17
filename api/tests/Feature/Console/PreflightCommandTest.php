<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PreflightCommandTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var list<string>
     */
    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        parent::tearDown();
    }

    public function test_missing_jwt_secret_is_a_blocking_failure(): void
    {
        config([
            'app.key' => 'base64:test-app-key',
            'savor.jwt.secret' => null,
        ]);

        $this->artisan('savor:preflight')
            ->expectsOutputToContain('[FAIL] JWT_SECRET: JWT_SECRET 未配置')
            ->assertFailed();
    }

    public function test_complete_configuration_passes_non_strict_and_strict_reports_warnings(): void
    {
        $privateKeyPath = $this->temporaryFile('savor-preflight-key-', 'dummy key fixture');
        $certificatePath = $this->temporaryFile('savor-preflight-cert-', 'dummy certificate fixture');
        config([
            'app.key' => 'base64:test-app-key',
            'app.env' => 'production',
            'app.debug' => false,
            'savor.jwt.secret' => 'test-jwt-secret-not-production',
            'cache.default' => 'array',
            'savor.print.driver' => 'webhook',
            'services.wechat.mini_app_id' => 'wx-test-appid',
            'services.wechat.mini_app_secret' => 'test-mini-secret',
            'services.wechat.pay' => [
                'mch_id' => 'mch-test-001',
                'serial_no' => 'merchant-serial-001',
                'private_key_path' => $privateKeyPath,
                'api_v3_key' => str_repeat('a', 32),
                'platform_certificate_path' => $certificatePath,
                'notify_url' => 'https://pay.example.test/api/pay/notify',
            ],
        ]);

        $this->artisan('savor:preflight')
            ->expectsOutputToContain('[OK] APP_KEY')
            ->expectsOutputToContain('[OK] JWT_SECRET')
            ->expectsOutputToContain('[OK] 微信支付')
            ->expectsOutputToContain('汇总: passed=')
            ->assertSuccessful();

        $this->artisan('savor:preflight --strict')
            ->expectsOutputToContain('[WARN] 数据库')
            ->assertFailed();
    }

    public function test_invalid_wechat_pay_key_or_missing_certificate_fails(): void
    {
        config([
            'app.key' => 'base64:test-app-key',
            'savor.jwt.secret' => 'test-jwt-secret-not-production',
            'services.wechat.mini_app_id' => 'wx-test-appid',
            'services.wechat.pay.mch_id' => 'mch-test-001',
            'services.wechat.pay.serial_no' => 'merchant-serial-001',
            'services.wechat.pay.private_key_path' => 'missing-private-key.pem',
            'services.wechat.pay.api_v3_key' => 'too-short',
            'services.wechat.pay.platform_certificate_path' => 'missing-cert.pem',
            'services.wechat.pay.notify_url' => 'http://example.test/api/pay/notify',
        ]);

        $this->artisan('savor:preflight')
            ->expectsOutputToContain('[FAIL] 微信支付: APIv3 密钥长度必须为 32 位')
            ->assertFailed();
    }

    public function test_mock_wechat_login_is_blocked_by_preflight_in_production(): void
    {
        $this->app->detectEnvironment(static fn (): string => 'production');
        config([
            'app.key' => 'base64:test-app-key',
            'app.env' => 'production',
            'app.debug' => false,
            'savor.jwt.secret' => 'test-jwt-secret-not-production',
            'services.wechat.mini_mock' => true,
        ]);

        $this->artisan('savor:preflight')
            ->expectsOutputToContain('[FAIL] 微信登录: WECHAT_MINI_MOCK 已开启')
            ->assertFailed();
    }

    private function temporaryFile(string $prefix, string $contents): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.$prefix.bin2hex(random_bytes(4)).'.pem';
        file_put_contents($path, $contents);
        $this->temporaryFiles[] = $path;

        return $path;
    }
}
