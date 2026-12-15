<?php

declare(strict_types=1);

namespace Tests\Feature\Exceptions;

use Tests\TestCase;

class ApiExceptionRendererTest extends TestCase
{
    public function test_returns_a_json_envelope_for_an_unknown_api_route(): void
    {
        $response = $this->get('/api/not-found');

        $response->assertNotFound()
            ->assertJsonPath('code', 40400)
            ->assertJsonPath('message', '请求的资源不存在')
            ->assertJsonPath('data', null);

        $traceId = $response->headers->get('X-Trace-Id');

        $this->assertIsString($traceId);
        $this->assertNotSame('', $traceId);
        $this->assertSame($traceId, $response->json('traceId'));
        $this->assertStringStartsWith('application/json', (string) $response->headers->get('Content-Type'));
    }

    public function test_returns_a_json_envelope_for_an_unsupported_method(): void
    {
        $response = $this->post('/api/health');

        $response->assertMethodNotAllowed()
            ->assertJsonPath('code', 40500)
            ->assertJsonPath('message', '请求方法不被允许')
            ->assertJsonPath('data', null);
    }
}
