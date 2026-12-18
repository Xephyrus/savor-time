<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Middleware;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_api_responses_include_baseline_security_headers(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            ->assertHeaderMissing('X-Powered-By');
    }

    public function test_php_version_header_is_removed_from_responses(): void
    {
        Route::get('/api/security-headers-test', static function () {
            return response()->json(['ok' => true])->header('X-Powered-By', 'PHP/8.5.14');
        });

        $this->getJson('/api/security-headers-test')
            ->assertOk()
            ->assertHeaderMissing('X-Powered-By');
    }
}
