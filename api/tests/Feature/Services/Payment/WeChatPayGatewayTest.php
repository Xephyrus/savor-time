<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Payment;

use App\Enums\ErrorCode;
use App\Exceptions\BizException;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\Payment\WeChatPayGateway;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use Throwable;

class WeChatPayGatewayTest extends TestCase
{
    /**
     * @var list<string>
     */
    private array $temporaryFiles = [];

    private ?string $temporaryDirectory = null;

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        if ($this->temporaryDirectory !== null && is_dir($this->temporaryDirectory)) {
            rmdir($this->temporaryDirectory);
        }

        parent::tearDown();
    }

    public function test_create_payment_signs_request_and_returns_signed_mini_program_parameters(): void
    {
        $keys = $this->prepareKeys();
        $this->configureGateway($keys);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.mch.weixin.qq.com/v3/pay/transactions/jsapi' => Http::response([
                'prepay_id' => 'wx-prepay-001',
            ]),
        ]);
        $gateway = new WeChatPayGateway;
        $transaction = new PaymentTransaction;
        $transaction->forceFill(['out_trade_no' => 'SO20261216000001', 'amount' => 1800]);
        $user = new User;
        $user->forceFill(['openid' => 'openid-test-001']);
        $order = new Order;
        $order->forceFill(['order_no' => 'SO20261216000001']);

        $params = $gateway->createPayment($order, $user, $transaction);

        $this->assertSame('wx-test-appid', $params['appId']);
        $this->assertSame('prepay_id=wx-prepay-001', $params['package']);
        $this->assertSame('RSA', $params['signType']);
        $this->assertSame(1, openssl_verify(
            $params['appId']."\n".$params['timeStamp']."\n".$params['nonceStr']."\n".$params['package']."\n",
            base64_decode($params['paySign'], true),
            $keys['public_key'],
            OPENSSL_ALGO_SHA256,
        ));

        Http::assertSent(function (ClientRequest $request): bool {
            $authorization = $request->header('Authorization')[0] ?? '';

            if (
                ! str_starts_with($authorization, 'WECHATPAY2-SHA256-RSA2048 ')
                || preg_match('/mchid="([^"]+)"/', $authorization, $mchMatch) !== 1
                || preg_match('/nonce_str="([^"]+)"/', $authorization, $nonceMatch) !== 1
                || preg_match('/signature="([^"]+)"/', $authorization, $signatureMatch) !== 1
                || preg_match('/timestamp="([^"]+)"/', $authorization, $timestampMatch) !== 1
                || preg_match('/serial_no="([^"]+)"/', $authorization, $serialMatch) !== 1
            ) {
                return false;
            }

            $message = "POST\n/v3/pay/transactions/jsapi\n{$timestampMatch[1]}\n{$nonceMatch[1]}\n{$request->body()}\n";

            return $mchMatch[1] === 'mch-test-001'
                && $serialMatch[1] === 'merchant-serial-001'
                && $request->data()['amount']['total'] === 1800
                && $request->data()['payer']['openid'] === 'openid-test-001'
                && $request->data()['notify_url'] === 'https://pay.example.test/api/pay/notify'
                && $serialMatch[1] !== ''
                && openssl_verify($message, base64_decode($signatureMatch[1], true), $this->publicKeyForCurrentKeys(), OPENSSL_ALGO_SHA256) === 1;
        });
    }

    public function test_verify_notification_authenticates_and_decrypts_aes_gcm_resource(): void
    {
        $keys = $this->prepareKeys();
        $apiV3Key = '0123456789abcdef0123456789abcdef';
        $this->configureGateway($keys, $apiV3Key);
        $resource = [
            'appid' => 'wx-test-appid',
            'mchid' => 'mch-test-001',
            'out_trade_no' => 'SO20261216000001',
            'transaction_id' => 'wx-txn-001',
            'trade_state' => 'SUCCESS',
            'amount' => ['total' => 1800, 'currency' => 'CNY'],
        ];
        $gateway = new WeChatPayGateway;

        $result = $gateway->verifyNotification($this->notificationRequest($keys, $apiV3Key, $resource));

        $this->assertSame('TRANSACTION.SUCCESS', $result['event_type']);
        $this->assertSame('SO20261216000001', $result['resource']['out_trade_no']);
        $this->assertSame(1800, $result['resource']['amount']['total']);

        try {
            $gateway->verifyNotification($this->notificationRequest($keys, $apiV3Key, $resource, true));
            $this->fail('A tampered callback body must be rejected.');
        } catch (BizException $exception) {
            $this->assertSame(ErrorCode::PaymentNotificationInvalid, $exception->errorCode);
        }
    }

    public function test_refund_request_is_signed_and_query_refund_returns_upstream_status(): void
    {
        $keys = $this->prepareKeys();
        $this->configureGateway($keys);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.mch.weixin.qq.com/v3/refund/domestic/refunds' => Http::response([
                'refund_id' => 'wx-refund-001',
                'out_refund_no' => 'RFSO20261216000001',
                'out_trade_no' => 'SO20261216000001',
                'transaction_id' => 'wx-txn-001',
                'status' => 'PROCESSING',
                'amount' => ['refund' => 1800, 'total' => 1800, 'currency' => 'CNY'],
            ]),
            'https://api.mch.weixin.qq.com/v3/refund/domestic/refunds/RFSO20261216000001' => Http::response([
                'refund_id' => 'wx-refund-001',
                'out_refund_no' => 'RFSO20261216000001',
                'out_trade_no' => 'SO20261216000001',
                'status' => 'SUCCESS',
                'amount' => ['refund' => 1800, 'total' => 1800],
            ]),
        ]);
        $gateway = new WeChatPayGateway;
        $order = new Order;
        $order->forceFill(['order_no' => 'SO20261216000001']);
        $payment = new PaymentTransaction;
        $payment->forceFill(['amount' => 1800]);
        $refund = new PaymentTransaction;
        $refund->forceFill(['out_trade_no' => 'RFSO20261216000001', 'amount' => 1800]);

        $result = $gateway->refund($order, $payment, $refund, '顾客取消订单');

        $this->assertSame('wx-refund-001', $result['refund_id']);
        $this->assertSame('PROCESSING', $result['status']);
        Http::assertSent(function (ClientRequest $request): bool {
            $authorization = $request->header('Authorization')[0] ?? '';

            if (
                $request->method() !== 'POST'
                || $request->url() !== 'https://api.mch.weixin.qq.com/v3/refund/domestic/refunds'
                || $request->data()['out_refund_no'] !== 'RFSO20261216000001'
                || $request->data()['out_trade_no'] !== 'SO20261216000001'
                || $request->data()['amount']['refund'] !== 1800
                || $request->data()['amount']['total'] !== 1800
                || $request->data()['reason'] !== '顾客取消订单'
                || preg_match('/nonce_str="([^"]+)"/', $authorization, $nonceMatch) !== 1
                || preg_match('/signature="([^"]+)"/', $authorization, $signatureMatch) !== 1
                || preg_match('/timestamp="([^"]+)"/', $authorization, $timestampMatch) !== 1
            ) {
                return false;
            }

            $message = "POST\n/v3/refund/domestic/refunds\n{$timestampMatch[1]}\n{$nonceMatch[1]}\n{$request->body()}\n";

            return openssl_verify($message, base64_decode($signatureMatch[1], true), $this->publicKeyForCurrentKeys(), OPENSSL_ALGO_SHA256) === 1;
        });

        $query = $gateway->queryRefund('RFSO20261216000001');
        $this->assertSame('SUCCESS', $query['status']);
        $this->assertSame('wx-refund-001', $query['refund_id']);
        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'GET'
            && $request->url() === 'https://api.mch.weixin.qq.com/v3/refund/domestic/refunds/RFSO20261216000001'
            && str_starts_with($request->header('Authorization')[0] ?? '', 'WECHATPAY2-SHA256-RSA2048 '));
    }

    /**
     * @return array{private_path: string, certificate_path: string, serial: string, public_key: string}
     */
    private function prepareKeys(): array
    {
        $this->temporaryDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'savor-time-pay-'.bin2hex(random_bytes(4));
        mkdir($this->temporaryDirectory);
        $privatePath = $this->temporaryDirectory.DIRECTORY_SEPARATOR.'merchant.pem';
        $certificatePath = $this->temporaryDirectory.DIRECTORY_SEPARATOR.'platform.pem';
        $process = new Process([
            $this->opensslBinary(),
            'req',
            '-x509',
            '-newkey',
            'rsa:2048',
            '-keyout',
            $privatePath,
            '-out',
            $certificatePath,
            '-days',
            '1',
            '-nodes',
            '-subj',
            '/CN=savor-time-test',
        ]);
        $process->setTimeout(30);
        $process->mustRun();
        $this->temporaryFiles = [$privatePath, $certificatePath];
        $privatePem = (string) file_get_contents($privatePath);
        $certificatePem = (string) file_get_contents($certificatePath);
        $privateKey = openssl_pkey_get_private($privatePem);
        $this->assertNotFalse($privateKey);
        $details = openssl_pkey_get_details($privateKey);
        $this->assertIsArray($details);
        $parsed = openssl_x509_parse($certificatePem);
        $this->assertIsArray($parsed);

        return [
            'private_path' => $privatePath,
            'certificate_path' => $certificatePath,
            'serial' => (string) $parsed['serialNumberHex'],
            'public_key' => (string) $details['key'],
        ];
    }

    /**
     * @param  array{private_path: string, certificate_path: string, serial: string, public_key: string}  $keys
     */
    private function configureGateway(array $keys, string $apiV3Key = '0123456789abcdef0123456789abcdef'): void
    {
        config([
            'services.wechat.mini_app_id' => 'wx-test-appid',
            'services.wechat.pay' => [
                'mch_id' => 'mch-test-001',
                'sub_mch_id' => null,
                'serial_no' => 'merchant-serial-001',
                'private_key_path' => $keys['private_path'],
                'api_v3_key' => $apiV3Key,
                'platform_certificate_path' => $keys['certificate_path'],
                'notify_url' => 'https://pay.example.test/api/pay/notify',
                'api_base' => 'https://api.mch.weixin.qq.com',
                'notify_tolerance_seconds' => 300,
            ],
        ]);
    }

    /**
     * @param  array{private_path: string, certificate_path: string, serial: string, public_key: string}  $keys
     * @param  array<string, mixed>  $resource
     */
    private function notificationRequest(
        array $keys,
        string $apiV3Key,
        array $resource,
        bool $tamperBody = false,
    ): Request {
        $nonce = '0123456789ab';
        $associatedData = 'transaction';
        $tag = '';
        $ciphertext = openssl_encrypt(
            json_encode($resource, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'aes-256-gcm',
            $apiV3Key,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            $associatedData,
            16,
        );
        $this->assertNotFalse($ciphertext);
        $body = json_encode([
            'id' => 'evt-test-001',
            'event_type' => 'TRANSACTION.SUCCESS',
            'resource_type' => 'encrypt-resource',
            'resource' => [
                'algorithm' => 'AEAD_AES_256_GCM',
                'ciphertext' => base64_encode($ciphertext.$tag),
                'nonce' => $nonce,
                'associated_data' => $associatedData,
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $timestamp = (string) time();
        $headerNonce = 'callback-header-nonce';
        $privateKey = openssl_pkey_get_private((string) file_get_contents($keys['private_path']));
        $this->assertNotFalse($privateKey);
        openssl_sign($timestamp."\n".$headerNonce."\n".$body."\n", $signature, $privateKey, OPENSSL_ALGO_SHA256);
        $signedBody = $tamperBody ? $body.' ' : $body;

        return Request::create('/api/pay/notify', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_WECHATPAY_TIMESTAMP' => $timestamp,
            'HTTP_WECHATPAY_NONCE' => $headerNonce,
            'HTTP_WECHATPAY_SIGNATURE' => base64_encode($signature),
            'HTTP_WECHATPAY_SERIAL' => $keys['serial'],
        ], $signedBody);
    }

    private function publicKeyForCurrentKeys(): string
    {
        $privatePem = (string) file_get_contents((string) config('services.wechat.pay.private_key_path'));
        $privateKey = openssl_pkey_get_private($privatePem);
        $this->assertNotFalse($privateKey);
        $details = openssl_pkey_get_details($privateKey);
        $this->assertIsArray($details);

        return (string) $details['key'];
    }

    private function opensslBinary(): string
    {
        $candidates = [];
        $configured = getenv('OPENSSL_BINARY');
        $gitExecPath = new Process(['git', '--exec-path']);
        $gitExecPath->run();

        if ($gitExecPath->isSuccessful()) {
            $gitRoot = dirname(trim($gitExecPath->getOutput()), 3);
            $candidates[] = $gitRoot.DIRECTORY_SEPARATOR.'usr'.DIRECTORY_SEPARATOR.'bin'.DIRECTORY_SEPARATOR.'openssl.exe';
            $candidates[] = $gitRoot.DIRECTORY_SEPARATOR.'usr'.DIRECTORY_SEPARATOR.'bin'.DIRECTORY_SEPARATOR.'openssl';
        }

        $candidates = [...($configured !== false && $configured !== '' ? [$configured] : []), 'openssl', ...$candidates];

        foreach ($candidates as $candidate) {
            try {
                $probe = new Process([$candidate, 'version']);
                $probe->run();

                if ($probe->isSuccessful()) {
                    return $candidate;
                }
            } catch (Throwable) {
                continue;
            }
        }

        $this->fail('An OpenSSL CLI binary is required to generate test certificates.');
    }
}
