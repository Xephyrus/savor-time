<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\ErrorCode;
use App\Exceptions\BizException;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use JsonException;
use RuntimeException;

final class JwtService
{
    /**
     * @return array{access_token: string, token_type: string, expires_in: int, refresh_token: string, refresh_expires_in: int}
     */
    public function issueTokenPair(User $user): array
    {
        $now = now()->getTimestamp();
        $accessTtl = max(60, (int) config('savor.jwt.access_ttl_minutes', 60) * 60);
        $refreshTtl = max(3600, (int) config('savor.jwt.refresh_ttl_days', 30) * 86400);
        $refreshToken = bin2hex(random_bytes(32));

        Cache::put(
            $this->refreshCacheKey($refreshToken),
            ['user_id' => $user->getKey()],
            $refreshTtl,
        );

        return [
            'access_token' => $this->encodeToken([
                'iss' => (string) config('savor.jwt.issuer'),
                'sub' => (string) $user->getKey(),
                'iat' => $now,
                'nbf' => $now,
                'exp' => $now + $accessTtl,
                'jti' => (string) Str::uuid(),
                'typ' => 'access',
            ]),
            'token_type' => 'Bearer',
            'expires_in' => $accessTtl,
            'refresh_token' => $refreshToken,
            'refresh_expires_in' => $refreshTtl,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function validateAccessToken(string $token): array
    {
        $claims = $this->decodeAndVerify($token);

        if (
            ($claims['typ'] ?? null) !== 'access'
            || ! is_string($claims['jti'] ?? null)
            || ! is_numeric($claims['sub'] ?? null)
            || ! is_int($claims['exp'] ?? null)
            || ! is_int($claims['nbf'] ?? null)
            || $claims['iss'] !== config('savor.jwt.issuer')
        ) {
            throw new AuthenticationException;
        }

        if ($claims['exp'] <= now()->getTimestamp() || $claims['nbf'] > now()->getTimestamp()) {
            throw new AuthenticationException;
        }

        if (Cache::has($this->blacklistKey($claims['jti']))) {
            throw new AuthenticationException;
        }

        return $claims;
    }

    /**
     * @return array{access_token: string, token_type: string, expires_in: int, refresh_token: string, refresh_expires_in: int}
     */
    public function refresh(string $refreshToken): array
    {
        $key = $this->refreshCacheKey($refreshToken);
        $payload = Cache::get($key);

        if (! is_array($payload) || ! is_numeric($payload['user_id'] ?? null)) {
            throw new BizException(ErrorCode::InvalidRefreshToken);
        }

        $user = User::query()->find((int) $payload['user_id']);

        if (! $user instanceof User) {
            Cache::forget($key);

            throw new BizException(ErrorCode::InvalidRefreshToken);
        }

        Cache::forget($key);

        return $this->issueTokenPair($user);
    }

    public function revokeRefreshToken(string $refreshToken): void
    {
        Cache::forget($this->refreshCacheKey($refreshToken));
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    public function blacklistAccessToken(array $claims): void
    {
        if (! is_string($claims['jti'] ?? null) || ! is_int($claims['exp'] ?? null)) {
            return;
        }

        $seconds = $claims['exp'] - now()->getTimestamp();

        if ($seconds > 0) {
            Cache::put($this->blacklistKey($claims['jti']), true, $seconds);
        }
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function encodeToken(array $claims): string
    {
        $header = $this->base64UrlEncode(
            json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        );
        $payload = $this->base64UrlEncode(
            json_encode($claims, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        );
        $signature = $this->base64UrlEncode(
            hash_hmac('sha256', $header.'.'.$payload, $this->secret(), true),
        );

        return $header.'.'.$payload.'.'.$signature;
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeAndVerify(string $token): array
    {
        $parts = explode('.', $token);

        if (count($parts) !== 3) {
            throw new AuthenticationException;
        }

        [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;

        try {
            $header = json_decode($this->base64UrlDecode($encodedHeader), true, 512, JSON_THROW_ON_ERROR);
            $claims = json_decode($this->base64UrlDecode($encodedPayload), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new AuthenticationException;
        }

        if (! is_array($header) || ($header['alg'] ?? null) !== 'HS256' || ($header['typ'] ?? null) !== 'JWT') {
            throw new AuthenticationException;
        }

        $expected = hash_hmac('sha256', $encodedHeader.'.'.$encodedPayload, $this->secret(), true);
        $actual = $this->base64UrlDecode($encodedSignature);

        if (! hash_equals($expected, $actual) || ! is_array($claims)) {
            throw new AuthenticationException;
        }

        /** @var array<string, mixed> $claims */
        return $claims;
    }

    private function secret(): string
    {
        $secret = config('savor.jwt.secret');

        if (! is_string($secret) || strlen($secret) < 32) {
            throw new RuntimeException('JWT secret is not configured.');
        }

        return $secret;
    }

    private function refreshCacheKey(string $refreshToken): string
    {
        return 'auth:refresh:'.hash('sha256', $refreshToken);
    }

    private function blacklistKey(string $jti): string
    {
        return 'jwt:blacklist:'.$jti;
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $value): string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        if ($decoded === false) {
            throw new AuthenticationException;
        }

        return $decoded;
    }
}
