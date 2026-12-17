<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use App\Models\User;
use App\Services\Auth\JwtService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AuthControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_wechat_login_creates_customer_and_returns_token_pair(): void
    {
        config([
            'services.wechat.mini_app_id' => 'wx-test-appid',
            'services.wechat.mini_app_secret' => 'wx-test-secret',
            'services.wechat.mini_mock' => false,
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.weixin.qq.com/sns/jscode2session*' => Http::response([
                'openid' => 'openid-test-1',
                'unionid' => 'unionid-test-1',
            ]),
        ]);
        $this->travelTo('2026-12-16 08:00:00');

        $response = $this->postJson('/api/auth/wechat', [
            'code' => 'valid-code',
            'nickname' => '小好',
        ]);

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.expires_in', 3600)
            ->assertJsonPath('data.refresh_expires_in', 2592000)
            ->assertJsonPath('data.user.nickname', '小好')
            ->assertJsonStructure([
                'code',
                'message',
                'data' => [
                    'access_token',
                    'token_type',
                    'expires_in',
                    'refresh_token',
                    'refresh_expires_in',
                    'user' => ['id', 'name', 'nickname', 'avatar_url', 'phone'],
                ],
                'traceId',
            ]);
        $this->assertArrayNotHasKey('password', $response->json('data.user'));
        $this->assertDatabaseHas('users', [
            'openid' => 'openid-test-1',
            'unionid' => 'unionid-test-1',
            'nickname' => '小好',
        ]);
        Http::assertSentCount(1);

        $this->withToken($response->json('data.access_token'))
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.id', $response->json('data.user.id'))
            ->assertJsonPath('data.user.nickname', '小好');
    }

    public function test_wechat_login_returns_503_when_credentials_are_missing(): void
    {
        config([
            'services.wechat.mini_app_id' => null,
            'services.wechat.mini_app_secret' => null,
            'services.wechat.mini_mock' => false,
        ]);
        Http::preventStrayRequests();

        $this->postJson('/api/auth/wechat', ['code' => 'valid-code'])
            ->assertStatus(503)
            ->assertJsonPath('code', 50320)
            ->assertJsonPath('message', '微信登录尚未配置');
    }

    public function test_wechat_login_uses_mock_session_when_enabled(): void
    {
        config([
            'services.wechat.mini_app_id' => null,
            'services.wechat.mini_app_secret' => null,
            'services.wechat.mini_mock' => true,
        ]);
        Http::preventStrayRequests();

        $response = $this->postJson('/api/auth/wechat', [
            'code' => 'devtools-mock-code',
            'nickname' => '本地调试',
        ]);

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.user.nickname', '本地调试');
        $this->assertDatabaseHas('users', [
            'openid' => 'mock_'.substr(hash('sha256', 'devtools-mock-code'), 0, 28),
            'nickname' => '本地调试',
        ]);
        Http::assertNothingSent();
    }

    public function test_mock_session_is_ignored_in_production(): void
    {
        $this->app->detectEnvironment(static fn (): string => 'production');
        config([
            'services.wechat.mini_app_id' => null,
            'services.wechat.mini_app_secret' => null,
            'services.wechat.mini_mock' => true,
        ]);
        Http::preventStrayRequests();

        $this->postJson('/api/auth/wechat', ['code' => 'devtools-mock-code'])
            ->assertStatus(503)
            ->assertJsonPath('code', 50320);
        $this->assertDatabaseMissing('users', [
            'openid' => 'mock_'.substr(hash('sha256', 'devtools-mock-code'), 0, 28),
        ]);
    }

    public function test_wechat_provider_failure_returns_401_envelope(): void
    {
        config([
            'services.wechat.mini_app_id' => 'wx-test-appid',
            'services.wechat.mini_app_secret' => 'wx-test-secret',
            'services.wechat.mini_mock' => false,
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.weixin.qq.com/sns/jscode2session*' => Http::response([
                'errcode' => 40029,
                'errmsg' => 'invalid code',
            ]),
        ]);

        $this->postJson('/api/auth/wechat', ['code' => 'invalid-code'])
            ->assertUnauthorized()
            ->assertJsonPath('code', 40120)
            ->assertJsonPath('message', '微信登录凭证无效。请确认开发者工具已绑定真实 AppID（非游客模式）后重试');
    }

    public function test_refresh_rotates_tokens_and_logout_revokes_them(): void
    {
        $user = User::factory()->create();
        $tokens = app(JwtService::class)->issueTokenPair($user);

        $refreshResponse = $this->postJson('/api/auth/refresh', [
            'refresh_token' => $tokens['refresh_token'],
        ]);

        $refreshResponse->assertOk()->assertJsonStructure([
            'data' => ['access_token', 'token_type', 'expires_in', 'refresh_token', 'refresh_expires_in'],
        ]);
        $next = $refreshResponse->json('data');
        $this->assertNotSame($tokens['access_token'], $next['access_token']);
        $this->assertNotSame($tokens['refresh_token'], $next['refresh_token']);

        $this->postJson('/api/auth/refresh', ['refresh_token' => $tokens['refresh_token']])
            ->assertUnauthorized()
            ->assertJsonPath('code', 40130);

        $this->withToken($next['access_token'])
            ->postJson('/api/auth/logout', ['refresh_token' => $next['refresh_token']])
            ->assertOk()
            ->assertJsonPath('code', 0);
        $this->withToken($next['access_token'])
            ->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('code', 40100);
        $this->postJson('/api/auth/refresh', ['refresh_token' => $next['refresh_token']])
            ->assertUnauthorized()
            ->assertJsonPath('code', 40130);
    }

    public function test_protected_route_rejects_missing_or_tampered_token(): void
    {
        $this->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('code', 40100);
        $this->withToken('not-a-jwt')->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('code', 40100);
    }
}
