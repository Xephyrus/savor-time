<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

final class WechatAuthService
{
    public function __construct(private readonly WechatSessionClient $client) {}

    public function loginWithCode(
        string $code,
        ?string $nickname = null,
        ?string $avatarUrl = null,
    ): User {
        $session = $this->client->exchange($code);
        $openid = $session['openid'];
        $user = User::query()->where('openid', $openid)->first();

        if (! $user instanceof User) {
            $user = new User;
            $user->openid = $openid;
            $user->name = $nickname ?: '微信用户'.substr(hash('sha256', $openid), 0, 6);
            $user->email = 'wx_'.substr(hash('sha256', $openid), 0, 24).'@wechat.local';
            $user->password = Str::random(40);
        }

        if ($nickname !== null && $nickname !== '') {
            $user->nickname = $nickname;
        }

        if ($avatarUrl !== null && $avatarUrl !== '') {
            $user->avatar_url = $avatarUrl;
        }

        $user->unionid = $session['unionid'] ?? $user->unionid;
        $user->last_login_at = new Carbon;
        $user->save();

        return $user;
    }
}
