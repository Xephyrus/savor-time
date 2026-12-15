<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Api;

use Tests\TestCase;

class HealthControllerTest extends TestCase
{
    public function test_returns_health_envelope_with_trace_header(): void
    {
        $this->travelTo('2026-12-16 00:00:00');

        $response = $this->getJson('/api/health');

        $response->assertOk()
            ->assertJsonStructure([
                'code',
                'message',
                'data' => ['status', 'service', 'version', 'timestamp'],
                'traceId',
            ])
            ->assertJsonPath('code', 0)
            ->assertJsonPath('message', '服务运行正常')
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.service', 'savor-time-api')
            ->assertJsonPath('data.version', '0.1.0')
            ->assertJsonPath('data.timestamp', '2026-12-16T00:00:00+08:00');

        $traceId = $response->headers->get('X-Trace-Id');

        $this->assertIsString($traceId);
        $this->assertNotSame('', $traceId);
        $this->assertSame($traceId, $response->json('traceId'));
    }
}
