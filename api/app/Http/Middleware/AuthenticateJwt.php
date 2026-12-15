<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Auth\JwtService;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateJwt
{
    public function __construct(private readonly JwtService $jwt) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (! is_string($token) || $token === '') {
            throw new AuthenticationException;
        }

        $claims = $this->jwt->validateAccessToken($token);
        $user = User::query()->find((int) $claims['sub']);

        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        $request->attributes->set('jwt_claims', $claims);
        $request->setUserResolver(static fn (): User => $user);

        return $next($request);
    }
}
