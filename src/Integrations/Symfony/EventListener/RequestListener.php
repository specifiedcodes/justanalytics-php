<?php

declare(strict_types=1);

namespace JustAnalytics\Integrations\Symfony\EventListener;

use JustAnalytics\Context;
use JustAnalytics\JustAnalytics;
use JustAnalytics\Span;
use JustAnalytics\TraceContext;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Event\TerminateEvent;

/**
 * Symfony event listener for kernel.request and kernel.response events.
 *
 * Creates a server span on kernel.request, sets response attributes on
 * kernel.response, and flushes data on kernel.terminate.
 *
 * @package JustAnalytics\Integrations\Symfony\EventListener
 */
class RequestListener
{
    /** The current request span, stored per-request */
    private ?Span $requestSpan = null;

    /**
     * Handle kernel.request: create a server span.
     *
     * @param RequestEvent $event
     */
    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || !JustAnalytics::isInitialized()) {
            return;
        }

        $request = $event->getRequest();

        // Parse incoming traceparent header
        $traceparent = $request->headers->get('traceparent');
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

        $method = $request->getMethod();
        $path = $request->getPathInfo();
        $operationName = "{$method} {$path}";

        /** @var Span $span */
        $span = JustAnalytics::startSpan($operationName, Span::KIND_SERVER, [
            'http.method' => $method,
            'http.url' => $request->getUri(),
            'http.target' => $path,
            'http.host' => $request->getHost(),
            'http.scheme' => $request->getScheme(),
            'http.user_agent' => $request->headers->get('User-Agent', ''),
            'http.request_content_length' => $request->headers->get('Content-Length'),
            'net.host.ip' => $request->getClientIp(),
        ]);

        $this->requestSpan = $span;
    }

    /**
     * Handle kernel.response: set response attributes on the span.
     *
     * @param ResponseEvent $event
     */
    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest() || $this->requestSpan === null) {
            return;
        }

        $response = $event->getResponse();
        $statusCode = $response->getStatusCode();

        $this->requestSpan->setAttribute('http.status_code', $statusCode);

        // Try to get route name from the request attributes
        $request = $event->getRequest();
        $routeName = $request->attributes->get('_route');
        if ($routeName !== null) {
            $method = $request->getMethod();
            $this->requestSpan->updateOperationName("{$method} {$routeName}");
        }

        if ($statusCode >= 500) {
            $this->requestSpan->setStatus(Span::STATUS_ERROR, "HTTP {$statusCode}");
        } else {
            $this->requestSpan->setStatus(Span::STATUS_OK);
        }

        // Add traceparent to response headers
        $response->headers->set(
            'traceparent',
            TraceContext::serializeTraceparent($this->requestSpan->traceId, $this->requestSpan->id),
        );
    }

    /**
     * Handle kernel.terminate: finish span and flush data.
     *
     * @param TerminateEvent $event
     */
    public function onKernelTerminate(TerminateEvent $event): void
    {
        if ($this->requestSpan !== null) {
            JustAnalytics::finishSpan($this->requestSpan);
            $this->requestSpan = null;
        }

        JustAnalytics::flush();
    }
}
