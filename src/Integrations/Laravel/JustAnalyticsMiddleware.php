<?php

declare(strict_types=1);

namespace JustAnalytics\Integrations\Laravel;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use JustAnalytics\Context;
use JustAnalytics\JustAnalytics;
use JustAnalytics\Span;
use JustAnalytics\TraceContext;

/**
 * Laravel HTTP middleware for JustAnalytics.
 *
 * Creates a server span for each incoming HTTP request, reads incoming
 * traceparent headers for distributed trace propagation, captures exceptions,
 * and flushes telemetry data at the end of the request.
 *
 * @package JustAnalytics\Integrations\Laravel
 */
class JustAnalyticsMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param Request $request
     * @param Closure $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next): mixed
    {
        if (!JustAnalytics::isInitialized()) {
            return $next($request);
        }

        // Parse incoming traceparent header for distributed tracing
        $traceparent = $request->header('traceparent');
        $traceId = null;
        $parentSpanId = null;

        if ($traceparent !== null) {
            $parsed = TraceContext::parseTraceparent($traceparent);
            if ($parsed !== null) {
                $traceId = $parsed['traceId'];
                $parentSpanId = $parsed['parentSpanId'];
            }
        }

        if ($traceId === null) {
            $traceId = TraceContext::generateTraceId();
        }

        Context::setTraceId($traceId);

        // Build operation name from HTTP method and path
        $method = $request->method();
        $path = $request->path();
        $operationName = "{$method} /{$path}";

        // Create server span
        $span = JustAnalytics::startSpan($operationName, Span::KIND_SERVER, [
            'http.method' => $method,
            'http.url' => $request->fullUrl(),
            'http.target' => '/' . $path,
            'http.host' => $request->getHost(),
            'http.scheme' => $request->getScheme(),
            'http.user_agent' => $request->userAgent() ?? '',
            'http.request_content_length' => $request->header('Content-Length'),
            'net.host.ip' => $request->ip(),
        ]);

        try {
            /** @var Response $response */
            $response = $next($request);

            $statusCode = $response->getStatusCode();
            $span->setAttribute('http.status_code', $statusCode);
            $span->setAttribute('http.response_content_length', strlen((string) $response->getContent()));

            // Update operation name with matched route if available
            $route = $request->route();
            if ($route !== null && method_exists($route, 'uri')) {
                $routePattern = $route->uri();
                $span->updateOperationName("{$method} /{$routePattern}");
            }

            if ($statusCode >= 500) {
                $span->setStatus(Span::STATUS_ERROR, "HTTP {$statusCode}");
            } else {
                $span->setStatus(Span::STATUS_OK);
            }

            // Add traceparent to response headers for correlation
            $response->headers->set(
                'traceparent',
                TraceContext::serializeTraceparent($span->traceId, $span->id),
            );

            return $response;
        } catch (\Throwable $e) {
            $span->setStatus(Span::STATUS_ERROR, $e->getMessage());
            $span->setAttribute('error.type', get_class($e));
            $span->setAttribute('error.message', $e->getMessage());

            // Capture the exception
            JustAnalytics::captureException($e);

            throw $e;
        } finally {
            JustAnalytics::finishSpan($span);
            JustAnalytics::flush();
        }
    }
}
