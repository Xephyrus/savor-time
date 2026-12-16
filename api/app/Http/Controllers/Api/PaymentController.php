<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Contracts\PaymentGateway;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Payment\PaymentService;
use App\Support\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    public function store(Request $request, string $orderNo): JsonResponse
    {
        return ApiResponse::success(
            $this->payments->initiate($this->user($request), $orderNo),
            '支付参数已创建',
        );
    }

    public function notify(Request $request, PaymentGateway $gateway): JsonResponse
    {
        $notification = $gateway->verifyNotification($request);
        $this->payments->handleNotification($notification);

        return response()->json(['code' => 'SUCCESS', 'message' => '成功']);
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new AuthenticationException;
        }

        return $user;
    }
}
