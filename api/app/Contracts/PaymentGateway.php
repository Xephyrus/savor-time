<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\User;
use Illuminate\Http\Request;

interface PaymentGateway
{
    /**
     * @return array<string, string>
     */
    public function createPayment(Order $order, User $user, PaymentTransaction $transaction): array;

    /**
     * @return array<string, mixed>
     */
    public function queryPayment(string $outTradeNo): array;

    /**
     * @return array{event_type: string|null, resource: array<string, mixed>}
     */
    public function verifyNotification(Request $request): array;
}
