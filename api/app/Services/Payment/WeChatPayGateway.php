<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Contracts\PaymentGateway;
use App\Enums\ErrorCode;
use App\Exceptions\BizException;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use JsonException;
use OpenSSLAsymmetricKey;

final class WeChatPayGateway implements PaymentGateway
{
    public function ensureConfigured(): void
    {
        [, , , $privateKeyPath] = $this->merchantConfig();
        $this->privateKey($privateKeyPath);
        $this->notifyUrl();
        $this->platformCertificate();
        $this->apiV3Key();
    }

    /**
     * @return array<string, string>
     */
    public function createPayment(Order $order, User $user, PaymentTransaction $transaction): array
    {
        [$appId, $mchId, $serialNo, $privateKeyPath] = $this->merchantConfig();

        if (! is_string($user->openid) || $user->openid === '') {
            throw new BizException(ErrorCode::WechatAuthFailed, '请先完成微信登录');
        }

        $path = '/v3/pay/transactions/jsapi';
        $payload = [
            'appid' => $appId,
            'mchid' => $mchId,
            'description' => '好食光订单 '.$order->order_no,
            'out_trade_no' => $transaction->out_trade_no,
            'notify_url' => $this->notifyUrl(),
            'amount' => ['total' => (int) $transaction->amount, 'currency' => 'CNY'],
            'payer' => ['openid' => $user->openid],
        ];
        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $privateKey = $this->privateKey($privateKeyPath);
        $response = Http::withHeaders([
            'Authorization' => $this->authorization('POST', $path, $body, $mchId, $serialNo, $privateKey),
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ])->timeout(10)->withBody($body, 'application/json')->post($this->apiBase().$path);
        $data = $response->json();

        if (! $response->successful() || ! is_array($data) || empty($data['prepay_id'])) {
            $this->logUpstreamFailure('wechat_pay.prepay_failed', $response, $data);

            throw new BizException(ErrorCode::PaymentGatewayError);
        }

        $timeStamp = (string) now()->getTimestamp();
        $nonceStr = bin2hex(random_bytes(16));
        $package = 'prepay_id='.(string) $data['prepay_id'];
        $message = $appId."\n".$timeStamp."\n".$nonceStr."\n".$package."\n";

        return [
            'appId' => $appId,
            'timeStamp' => $timeStamp,
            'nonceStr' => $nonceStr,
            'package' => $package,
            'signType' => 'RSA',
            'paySign' => $this->signMessage($message, $privateKey),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function queryPayment(string $outTradeNo): array
    {
        [$appId, $mchId, $serialNo, $privateKeyPath] = $this->merchantConfig();
        $path = '/v3/pay/transactions/out-trade-no/'.rawurlencode($outTradeNo).'?mchid='.rawurlencode($mchId);
        $privateKey = $this->privateKey($privateKeyPath);
        $response = Http::withHeaders([
            'Authorization' => $this->authorization('GET', $path, '', $mchId, $serialNo, $privateKey),
            'Accept' => 'application/json',
        ])->timeout(10)->get($this->apiBase().$path);
        $data = $response->json();

        if ($response->status() === 404 && is_array($data) && ($data['code'] ?? null) === 'ORDER_NOT_EXIST') {
            return ['trade_state' => 'NOTPAY', 'out_trade_no' => $outTradeNo];
        }

        if (! $response->successful() || ! is_array($data)) {
            $this->logUpstreamFailure('wechat_pay.query_failed', $response, $data);

            throw new BizException(ErrorCode::PaymentGatewayError);
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function refund(
        Order $order,
        PaymentTransaction $payment,
        PaymentTransaction $refund,
        ?string $reason = null,
    ): array {
        [, $mchId, $serialNo, $privateKeyPath] = $this->merchantConfig();
        $path = '/v3/refund/domestic/refunds';
        $payload = [
            'out_trade_no' => $order->order_no,
            'out_refund_no' => $refund->out_trade_no,
            'notify_url' => $this->notifyUrl(),
            'amount' => [
                'refund' => (int) $refund->amount,
                'total' => (int) $payment->amount,
                'currency' => 'CNY',
            ],
        ];

        if ($reason !== null && trim($reason) !== '') {
            $payload['reason'] = mb_substr(trim($reason), 0, 80, 'UTF-8');
        }

        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $privateKey = $this->privateKey($privateKeyPath);
        $response = Http::withHeaders([
            'Authorization' => $this->authorization('POST', $path, $body, $mchId, $serialNo, $privateKey),
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ])->timeout(10)->withBody($body, 'application/json')->post($this->apiBase().$path);
        $data = $response->json();

        if (
            ! $response->successful()
            || ! is_array($data)
            || ! is_string($data['refund_id'] ?? null)
            || ! in_array($data['status'] ?? null, ['SUCCESS', 'PROCESSING'], true)
        ) {
            $this->logUpstreamFailure('wechat_pay.refund_failed', $response, $data);

            throw new BizException(ErrorCode::PaymentGatewayError);
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function queryRefund(string $outRefundNo): array
    {
        [, $mchId, $serialNo, $privateKeyPath] = $this->merchantConfig();
        $path = '/v3/refund/domestic/refunds/'.rawurlencode($outRefundNo);
        $privateKey = $this->privateKey($privateKeyPath);
        $response = Http::withHeaders([
            'Authorization' => $this->authorization('GET', $path, '', $mchId, $serialNo, $privateKey),
            'Accept' => 'application/json',
        ])->timeout(10)->get($this->apiBase().$path);
        $data = $response->json();

        if (
            $response->status() === 404
            && is_array($data)
            && in_array($data['code'] ?? null, ['RESOURCE_NOT_EXISTS', 'REFUND_NOT_EXIST'], true)
        ) {
            return ['status' => 'NOT_FOUND', 'out_refund_no' => $outRefundNo];
        }

        if (! $response->successful() || ! is_array($data)) {
            $this->logUpstreamFailure('wechat_pay.refund_query_failed', $response, $data);

            throw new BizException(ErrorCode::PaymentGatewayError);
        }

        return $data;
    }

    /**
     * @return array{event_type: string|null, resource: array<string, mixed>}
     */
    public function verifyNotification(Request $request): array
    {
        $timestamp = $request->header('Wechatpay-Timestamp');
        $nonce = $request->header('Wechatpay-Nonce');
        $signature = $request->header('Wechatpay-Signature');
        $serial = $request->header('Wechatpay-Serial');

        if (
            ! is_string($timestamp) || ! ctype_digit($timestamp)
            || ! is_string($nonce) || $nonce === ''
            || ! is_string($signature) || $signature === ''
            || ! is_string($serial) || $serial === ''
        ) {
            throw new BizException(ErrorCode::PaymentNotificationInvalid);
        }

        $tolerance = max(1, (int) config('services.wechat.pay.notify_tolerance_seconds', 300));

        if (abs(now()->getTimestamp() - (int) $timestamp) > $tolerance) {
            throw new BizException(ErrorCode::PaymentNotificationInvalid);
        }

        $certificate = $this->platformCertificate();
        $parsed = openssl_x509_parse($certificate);
        $certificateSerial = is_array($parsed) ? (string) ($parsed['serialNumberHex'] ?? '') : '';

        if ($this->normalizeSerial($certificateSerial) !== $this->normalizeSerial($serial)) {
            throw new BizException(ErrorCode::PaymentNotificationInvalid);
        }

        $publicKey = openssl_pkey_get_public($certificate);
        $rawSignature = base64_decode($signature, true);
        $body = $request->getContent();
        $message = $timestamp."\n".$nonce."\n".$body."\n";

        if (
            $publicKey === false
            || $rawSignature === false
            || openssl_verify($message, $rawSignature, $publicKey, OPENSSL_ALGO_SHA256) !== 1
        ) {
            throw new BizException(ErrorCode::PaymentNotificationInvalid);
        }

        try {
            $envelope = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new BizException(ErrorCode::PaymentNotificationInvalid);
        }

        if (! is_array($envelope) || ! is_array($envelope['resource'] ?? null)) {
            throw new BizException(ErrorCode::PaymentNotificationInvalid);
        }

        $resource = $envelope['resource'];
        $associatedData = $resource['associated_data'] ?? '';

        if (
            ($resource['algorithm'] ?? null) !== 'AEAD_AES_256_GCM'
            || ! is_string($resource['ciphertext'] ?? null)
            || ! is_string($resource['nonce'] ?? null)
            || ! is_string($associatedData)
        ) {
            throw new BizException(ErrorCode::PaymentNotificationInvalid);
        }

        $ciphertext = base64_decode($resource['ciphertext'], true);
        $apiV3Key = $this->apiV3Key();

        if ($ciphertext === false || strlen($ciphertext) <= 16) {
            throw new BizException(ErrorCode::PaymentNotificationInvalid);
        }

        $tag = substr($ciphertext, -16);
        $encrypted = substr($ciphertext, 0, -16);
        $plaintext = openssl_decrypt(
            $encrypted,
            'aes-256-gcm',
            $apiV3Key,
            OPENSSL_RAW_DATA,
            $resource['nonce'],
            $tag,
            $associatedData,
        );

        if ($plaintext === false) {
            throw new BizException(ErrorCode::PaymentNotificationInvalid);
        }

        try {
            $transaction = json_decode($plaintext, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new BizException(ErrorCode::PaymentNotificationInvalid);
        }

        if (! is_array($transaction)) {
            throw new BizException(ErrorCode::PaymentNotificationInvalid);
        }

        /** @var array<string, mixed> $transaction */
        return [
            'event_type' => is_string($envelope['event_type'] ?? null) ? $envelope['event_type'] : null,
            'resource' => $transaction,
        ];
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: string}
     */
    private function merchantConfig(): array
    {
        $appId = config('services.wechat.mini_app_id');
        $mchId = config('services.wechat.pay.mch_id');
        $serialNo = config('services.wechat.pay.serial_no');
        $privateKeyPath = config('services.wechat.pay.private_key_path');

        if (
            ! is_string($appId) || $appId === ''
            || ! is_string($mchId) || $mchId === ''
            || ! is_string($serialNo) || $serialNo === ''
            || ! is_string($privateKeyPath) || $privateKeyPath === ''
        ) {
            throw new BizException(ErrorCode::WechatPayNotConfigured);
        }

        return [$appId, $mchId, $serialNo, $this->resolvePath($privateKeyPath)];
    }

    private function apiBase(): string
    {
        return rtrim((string) config('services.wechat.pay.api_base', 'https://api.mch.weixin.qq.com'), '/');
    }

    private function notifyUrl(): string
    {
        $configured = config('services.wechat.pay.notify_url');
        $url = is_string($configured) && trim($configured) !== ''
            ? trim($configured)
            : url('/api/pay/notify');

        if (! str_starts_with($url, 'https://')) {
            throw new BizException(ErrorCode::WechatPayNotConfigured, '微信支付通知地址必须是公网 HTTPS');
        }

        return $url;
    }

    private function privateKey(string $path): OpenSSLAsymmetricKey
    {
        $pem = @file_get_contents($path);

        if (! is_string($pem)) {
            throw new BizException(ErrorCode::WechatPayNotConfigured);
        }

        $key = openssl_pkey_get_private($pem);

        if ($key === false) {
            throw new BizException(ErrorCode::WechatPayNotConfigured);
        }

        return $key;
    }

    private function platformCertificate(): string
    {
        $path = config('services.wechat.pay.platform_certificate_path');

        if (! is_string($path) || $path === '') {
            throw new BizException(ErrorCode::WechatPayNotConfigured);
        }

        $certificate = @file_get_contents($this->resolvePath($path));

        if (! is_string($certificate)) {
            throw new BizException(ErrorCode::WechatPayNotConfigured);
        }

        return $certificate;
    }

    private function apiV3Key(): string
    {
        $key = config('services.wechat.pay.api_v3_key');

        if (! is_string($key) || strlen($key) !== 32) {
            throw new BizException(ErrorCode::WechatPayNotConfigured);
        }

        return $key;
    }

    private function resolvePath(string $path): string
    {
        return str_starts_with($path, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1
            ? $path
            : base_path($path);
    }

    private function authorization(
        string $method,
        string $path,
        string $body,
        string $mchId,
        string $serialNo,
        OpenSSLAsymmetricKey $privateKey,
    ): string {
        $timestamp = (string) now()->getTimestamp();
        $nonce = bin2hex(random_bytes(16));
        $message = $method."\n".$path."\n".$timestamp."\n".$nonce."\n".$body."\n";
        $signature = $this->signMessage($message, $privateKey);

        return sprintf(
            'WECHATPAY2-SHA256-RSA2048 mchid="%s",nonce_str="%s",signature="%s",timestamp="%s",serial_no="%s"',
            $mchId,
            $nonce,
            $signature,
            $timestamp,
            $serialNo,
        );
    }

    private function signMessage(string $message, OpenSSLAsymmetricKey $privateKey): string
    {
        if (! openssl_sign($message, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new BizException(ErrorCode::WechatPayNotConfigured);
        }

        return base64_encode($signature);
    }

    private function normalizeSerial(string $serial): string
    {
        return ltrim(strtoupper($serial), '0');
    }

    /**
     * @param  array<string, mixed>|mixed  $data
     */
    private function logUpstreamFailure(string $event, Response $response, mixed $data): void
    {
        Log::warning($event, [
            'http_status' => $response->status(),
            'error_code' => is_array($data) ? ($data['code'] ?? null) : null,
        ]);
    }
}
