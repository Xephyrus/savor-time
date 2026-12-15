<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class AssignTraceId
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $candidate = $request->header('X-Trace-Id');
        $traceId = is_string($candidate) && preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{7,63}$/', $candidate) === 1
            ? $candidate
            : (string) Str::uuid();

        Context::add('traceId', $traceId);

        $response = $next($request);
        $response->headers->set('X-Trace-Id', $traceId);

        return $response;
    }
}
