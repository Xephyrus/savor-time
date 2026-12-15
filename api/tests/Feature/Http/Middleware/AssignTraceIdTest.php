<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Middleware;

use Tests\TestCase;

class AssignTraceIdTest extends TestCase
{
    public function test_propagates_a_valid_incoming_trace_id(): void
    {
        $traceId = 'client-trace-12345';

        $response = $this->withHeader('X-Trace-Id', $traceId)->getJson('/api/health');

        $response->assertOk()
            ->assertHeader('X-Trace-Id', $traceId)
            ->assertJsonPath('traceId', $traceId);
    }

    public function test_replaces_an_invalid_incoming_trace_id_with_a_uuid(): void
    {
        $response = $this->withHeader('X-Trace-Id', 'short')->getJson('/api/health');

        $response->assertOk();

        $traceId = $response->headers->get('X-Trace-Id');

        $this->assertIsString($traceId);
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            $traceId,
        );
        $response->assertJsonPath('traceId', $traceId);
    }
}
