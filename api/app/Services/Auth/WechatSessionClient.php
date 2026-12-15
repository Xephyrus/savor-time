<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\ErrorCode;
use App\Exceptions\BizException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class WechatSessionClient
{
    /**
     * @return array{openid: string, unionid: string|null}
     */
    public function exchange(string $code): array
    {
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
            throw new BizException(ErrorCode::WechatAuthFailed);
        }

        return [
            'openid' => (string) $data['openid'],
            'unionid' => isset($data['unionid']) ? (string) $data['unionid'] : null,
        ];
    }
}
