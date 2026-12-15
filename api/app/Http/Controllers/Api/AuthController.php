<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LogoutRequest;
use App\Http\Requests\Auth\RefreshTokenRequest;
use App\Http\Requests\Auth\WechatLoginRequest;
use App\Models\User;
use App\Services\Auth\JwtService;
use App\Services\Auth\WechatAuthService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AuthController extends Controller
{
    public function __construct(
        private readonly JwtService $jwt,
        private readonly WechatAuthService $wechat,
    ) {}

    public function wechat(WechatLoginRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = $this->wechat->loginWithCode(
            $data['code'],
            $data['nickname'] ?? null,
            $data['avatar_url'] ?? null,
        );

        return ApiResponse::success([
            ...$this->jwt->issueTokenPair($user),
            'user' => $this->presentUser($user),
        ], '登录成功');
    }

    public function refresh(RefreshTokenRequest $request): JsonResponse
    {
        $tokens = $this->jwt->refresh($request->validated('refresh_token'));

        return ApiResponse::success($tokens, '令牌已刷新');
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success(['user' => $this->presentUser($user)]);
    }

    public function logout(LogoutRequest $request): JsonResponse
    {
        $claims = $request->attributes->get('jwt_claims');

        if (is_array($claims)) {
            $this->jwt->blacklistAccessToken($claims);
        }

        $refreshToken = $request->validated('refresh_token');

        if (is_string($refreshToken) && $refreshToken !== '') {
            $this->jwt->revokeRefreshToken($refreshToken);
        }

        return ApiResponse::success(null, '已退出登录');
    }

    /**
     * @return array<string, mixed>
     */
    private function presentUser(User $user): array
    {
        return [
            'id' => $user->getKey(),
            'name' => $user->name,
            'nickname' => $user->nickname,
            'avatar_url' => $user->avatar_url,
            'phone' => $user->phone,
        ];
    }
}
