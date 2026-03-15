<?php

declare(strict_types=1);

namespace JustAnalytics\Integrations\Guzzle;

use GuzzleHttp\Promise\PromiseInterface;
use JustAnalytics\Context;
use JustAnalytics\JustAnalytics;
use JustAnalytics\Span;
use JustAnalytics\TraceContext;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Guzzle middleware for auto-instrumenting outgoing HTTP requests.
 *
 * Creates client spans for each outgoing HTTP request, injects traceparent
 * headers for distributed trace propagation, and captures response attributes.
 *
 * Usage with Guzzle HandlerStack:
 * ```php
 * use GuzzleHttp\Client;
 * use GuzzleHttp\HandlerStack;
 * use JustAnalytics\Integrations\Guzzle\GuzzleMiddleware;
 *
 * $stack = HandlerStack::create();
 * $stack->push(GuzzleMiddleware::create(), 'justanalytics');
 *
 * $client = new Client(['handler' => $stack]);
 * ```
 *
 * @package JustAnalytics\Integrations\Guzzle
 */
final class GuzzleMiddleware
{
    /** URL patterns to exclude from instrumentation */
    private array $ignoreUrls;

    /**
     * Create a new GuzzleMiddleware.
     *
     * @param array<int, string|non-empty-string> $ignoreUrls URL patterns to exclude
     */
    public function __construct(array $ignoreUrls = [])
    {
        $defaultIgnore = [
            '/health',
            '/ready',
            '/live',
            '/favicon.ico',
            'justanalytics.up.railway.app',
        ];
        $this->ignoreUrls = array_merge($defaultIgnore, $ignoreUrls);
    }

    /**
     * Create a Guzzle middleware callable.
     *
     * @param array<int, string> $ignoreUrls URL patterns to exclude
     * @return callable Guzzle middleware function
     */
    public static function create(array $ignoreUrls = []): callable
    {
        $middleware = new self($ignoreUrls);
        return $middleware->__invoke(...);
    }

    /**
     * Guzzle middleware handler.
     *
     * @param callable $handler The next handler in the stack
     * @return callable The wrapped handler
     */
    public function __invoke(callable $handler): callable
    {
        return function (RequestInterface $request, array $options) use ($handler): PromiseInterface {
            $url = (string) $request->getUri();

            // Skip ignored URLs
            if ($this->shouldIgnore($url)) {
                return $handler($request, $options);
            }

            // Skip if SDK not initialized
            if (!JustAnalytics::isInitialized()) {
                return $handler($request, $options);
            }

            $method = $request->getMethod();
            $host = $request->getUri()->getHost();
            $path = $request->getUri()->getPath();
            $operationName = "{$method} {$host}{$path}";

            // Create client span
            /** @var Span $span */
            $span = JustAnalytics::startSpan($operationName, Span::KIND_CLIENT, [
                'http.method' => $method,
                'http.url' => $url,
                'http.target' => $path,
                'http.host' => $host,
                'http.scheme' => $request->getUri()->getScheme(),
                'net.peer.name' => $host,
                'net.peer.port' => $request->getUri()->getPort(),
            ]);

            // Inject traceparent header
            $traceparent = TraceContext::serializeTraceparent($span->traceId, $span->id);
            $request = $request->withHeader('traceparent', $traceparent);

            /** @var PromiseInterface $promise */
            $promise = $handler($request, $options);

            return $promise->then(
                function (ResponseInterface $response) use ($span): ResponseInterface {
                    $statusCode = $response->getStatusCode();
                    $span->setAttribute('http.status_code', $statusCode);
                    $span->setAttribute('http.response_content_length', $response->getBody()->getSize());

                    if ($statusCode >= 400) {
                        $span->setStatus(Span::STATUS_ERROR, "HTTP {$statusCode}");
                    } else {
                        $span->setStatus(Span::STATUS_OK);
                    }

                    JustAnalytics::finishSpan($span);
                    return $response;
                },
                function (\Throwable $reason) use ($span): void {
                    $span->setStatus(Span::STATUS_ERROR, $reason->getMessage());
                    $span->setAttribute('error.type', get_class($reason));
                    $span->setAttribute('error.message', $reason->getMessage());
                    JustAnalytics::finishSpan($span);
                    throw $reason;
                },
            );
        };
    }

    /**
     * Check if a URL should be ignored.
     *
     * @param string $url The URL to check
     * @return bool True if the URL should be ignored
     */
    private function shouldIgnore(string $url): bool
    {
        foreach ($this->ignoreUrls as $pattern) {
            if (str_contains($url, $pattern)) {
                return true;
            }
        }
        return false;
    }
}
