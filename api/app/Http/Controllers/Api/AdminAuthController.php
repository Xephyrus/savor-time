<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\ErrorCode;
use App\Exceptions\BizException;
use App\Http\Controllers\Controller;
use App\Http\Requests\AdminLoginRequest;
use App\Models\User;
use App\Services\Admin\StoreAccessService;
use App\Services\Auth\JwtService;
use App\Support\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

final class AdminAuthController extends Controller
{
    public function __construct(
        private readonly JwtService $jwt,
        private readonly StoreAccessService $access,
    ) {}

    public function login(AdminLoginRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = User::query()->where('email', $data['email'])->first();

        if (! $user instanceof User || ! Hash::check($data['password'], $user->password)) {
            throw new BizException(ErrorCode::InvalidCredentials);
        }

        if ($this->access->memberships($user)->isEmpty()) {
            throw new BizException(ErrorCode::Forbidden, '当前账号没有可用门店权限');
        }

        return ApiResponse::success([
            ...$this->jwt->issueTokenPair($user),
            'user' => $this->presentUser($user),
            'memberships' => $this->access->presentMemberships($user),
        ], '登录成功');
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        return ApiResponse::success([
            'user' => $this->presentUser($user),
            'memberships' => $this->access->presentMemberships($user),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function presentUser(User $user): array
    {
        return [
            'id' => $user->getKey(),
            'name' => $user->name,
            'email' => $user->email,
        ];
    }
}
