<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\ErrorCode;
use App\Exceptions\BizException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class WechatSessionClient
{
    /**
     * @return array{openid: string, unionid: string|null}
     */
    public function exchange(string $code): array
    {
        if ($this->shouldUseMock()) {
            Log::warning('wechat.auth.using_mock_session', [
                'reason' => $this->mockReason(),
            ]);

            return $this->mockSession($code);
        }

        $appId = config('services.wechat.mini_app_id');
        $appSecret = config('services.wechat.mini_app_secret');

        if (! is_string($appId) || $appId === '' || ! is_string($appSecret) || $appSecret === '') {
            throw new BizException(ErrorCode::WechatNotConfigured);
        }

        try {
            $response = Http::acceptJson()
                ->timeout(5)
                ->retry(2, 100)
                ->get('https://api.weixin.qq.com/sns/jscode2session', [
                    'appid' => $appId,
                    'secret' => $appSecret,
                    'js_code' => $code,
                    'grant_type' => 'authorization_code',
                ]);
        } catch (ConnectionException) {
            throw new BizException(ErrorCode::WechatAuthFailed);
        }

        $data = $response->json();

        if (! $response->successful() || ! is_array($data) || empty($data['openid']) || ! empty($data['errcode'])) {
            $errcode = is_array($data) ? ($data['errcode'] ?? null) : null;
            $errmsg = is_array($data) ? ($data['errmsg'] ?? null) : null;

            Log::warning('wechat.auth.jscode2session_failed', [
                'http_status' => $response->status(),
                'errcode' => $errcode,
                'errmsg' => $errmsg,
            ]);

            throw new BizException(ErrorCode::WechatAuthFailed, $this->messageForWechatError($errcode));
        }

        return [
            'openid' => (string) $data['openid'],
            'unionid' => isset($data['unionid']) ? (string) $data['unionid'] : null,
        ];
    }

    private function shouldUseMock(): bool
    {
        // 模拟登录只用于本地/测试联调；即使生产误配了开关也不得绕过微信校验。
        if (app()->environment('production')) {
            return false;
        }

        if ((bool) config('services.wechat.mini_mock')) {
            return true;
        }

        // 本地未填 AppSecret 时自动走模拟登录，方便开发者工具联调。
        if (! app()->environment('local')) {
            return false;
        }

        $secret = config('services.wechat.mini_app_secret');

        return ! is_string($secret) || $secret === '';
    }

    private function mockReason(): string
    {
        if ((bool) config('services.wechat.mini_mock')) {
            return 'WECHAT_MINI_MOCK=true';
        }

        return 'local_without_app_secret';
    }

    /**
     * @return array{openid: string, unionid: string|null}
     */
    private function mockSession(string $code): array
    {
        $seed = $code !== '' ? $code : 'local-dev';

        return [
            'openid' => 'mock_'.substr(hash('sha256', $seed), 0, 28),
            'unionid' => null,
        ];
    }

    private function messageForWechatError(mixed $errcode): string
    {
        return match ((int) $errcode) {
            40013 => '小程序 AppID 无效，请核对 api/.env 与微信公众平台',
            40125 => '小程序 AppSecret 无效，请重新生成并更新 api/.env',
            40029, 40163 => '微信登录凭证无效。请确认开发者工具已绑定真实 AppID（非游客模式）后重试',
            45011 => '微信登录调用过于频繁，请稍后再试',
            default => ErrorCode::WechatAuthFailed->message(),
        };
    }
}
