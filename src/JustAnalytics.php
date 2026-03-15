<?php

declare(strict_types=1);

namespace JustAnalytics;

/**
 * Static facade / public API for the JustAnalytics PHP SDK.
 *
 * Provides a convenient static interface to the singleton Client instance.
 * All methods delegate to the underlying Client.
 *
 * Usage:
 * ```php
 * use JustAnalytics\JustAnalytics;
 *
 * JustAnalytics::init([
 *     'siteId' => 'site_abc123',
 *     'apiKey' => 'ja_sk_your_api_key_here',
 *     'serviceName' => 'api-server',
 *     'environment' => 'production',
 * ]);
 *
 * $result = JustAnalytics::startSpan('process-order', 'internal', [], function (Span $span) {
 *     $span->setAttribute('order.id', '12345');
 *     return processOrder();
 * });
 *
 * JustAnalytics::captureException($exception, ['tags' => ['module' => 'payments']]);
 * JustAnalytics::flush();
 * ```
 *
 * @package JustAnalytics
 */
final class JustAnalytics
{
    /** Singleton client instance */
    private static ?Client $client = null;

    /**
     * Prevent instantiation.
     */
    private function __construct()
    {
    }

    /**
     * Get the singleton Client instance, creating one if necessary.
     *
     * @return Client
     */
    public static function getClient(): Client
    {
        if (self::$client === null) {
            self::$client = new Client();
        }
        return self::$client;
    }

    /**
     * Replace the singleton Client instance (for testing).
     *
     * @param Client|null $client Client instance or null to reset
     */
    public static function setClient(?Client $client): void
    {
        self::$client = $client;
    }

    /**
     * Initialize the JustAnalytics SDK.
     *
     * Must be called before any other SDK method. Can only be called once;
     * subsequent calls log a warning and are ignored.
     *
     * @param array<string, mixed> $options SDK configuration:
     *   - siteId: (string, required) Site ID from JustAnalytics dashboard
     *   - apiKey: (string, required) API key (format: ja_sk_...)
     *   - serviceName: (string, required) Service name
     *   - environment: (string, optional) Deployment environment
     *   - release: (string, optional) Release/version string
     *   - serverUrl: (string, optional) JustAnalytics server URL
     *   - debug: (bool, optional) Enable debug logging (default: false)
     *   - maxBatchSize: (int, optional) Max items per batch (default: 100)
     *   - enabled: (bool, optional) Enable/disable SDK (default: true)
     *   - async: (bool, optional) Use register_shutdown_function (default: false)
     *   - timeout: (int, optional) HTTP timeout in seconds (default: 5)
     * @throws \InvalidArgumentException If required fields are missing
     */
    public static function init(array $options): void
    {
        self::getClient()->init($options);
    }

    /**
     * Whether init() has been called successfully.
     *
     * @return bool
     */
    public static function isInitialized(): bool
    {
        return self::getClient()->isInitialized();
    }

    /**
     * Create a new span.
     *
     * When a callback is provided, the span is automatically ended and the
     * callback's return value is returned. When no callback is provided,
     * the span must be ended manually with finishSpan().
     *
     * @param string $name Operation name
     * @param string $op Span kind (default: 'internal')
     * @param array<string, mixed> $attributes Initial attributes
     * @param callable|null $callback Optional callback to execute within the span
     * @return Span|mixed The span (no callback) or the callback's return value
     *
     * @example
     * // With callback (auto-end):
     * $result = JustAnalytics::startSpan('db.query', 'client', ['db.system' => 'mysql'], function (Span $span) {
     *     return $db->query('SELECT * FROM users');
     * });
     *
     * // Without callback (manual end):
     * $span = JustAnalytics::startSpan('process-batch', 'internal');
     * try {
     *     processBatch();
     *     $span->setStatus('ok');
     * } catch (\Throwable $e) {
     *     $span->setStatus('error', $e->getMessage());
     *     throw $e;
     * } finally {
     *     JustAnalytics::finishSpan($span);
     * }
     */
    public static function startSpan(
        string $name,
        string $op = Span::KIND_INTERNAL,
        array $attributes = [],
        ?callable $callback = null,
    ): mixed {
        return self::getClient()->startSpan($name, $op, $attributes, $callback);
    }

    /**
     * Finish a manually-started span and enqueue it for transport.
     *
     * @param Span $span The span to finish
     */
    public static function finishSpan(Span $span): void
    {
        self::getClient()->finishSpan($span);
    }

    /**
     * Capture an exception and send it to JustAnalytics.
     *
     * Automatically attaches the current traceId, spanId, user context,
     * and tags from the request context.
     *
     * @param \Throwable $exception The exception to capture
     * @param array<string, mixed> $options Optional context:
     *   - tags: array<string, string> Additional tags
     *   - extra: array<string, mixed> Arbitrary extra data
     *   - user: array{id?: string, email?: string, username?: string} User context
     *   - level: string Severity level (debug, info, warning, error, fatal)
     *   - fingerprint: string[] Custom fingerprint for grouping
     * @return string Unique event ID, or empty string if SDK is disabled
     */
    public static function captureException(\Throwable $exception, array $options = []): string
    {
        return self::getClient()->captureException($exception, $options);
    }

    /**
     * Capture a message and send it to JustAnalytics.
     *
     * @param string $message The message string
     * @param string $level Severity level (default: 'info')
     * @param array<string, mixed> $options Optional tags, extra, user, fingerprint
     * @return string Unique event ID, or empty string if SDK is disabled
     */
    public static function captureMessage(string $message, string $level = 'info', array $options = []): string
    {
        return self::getClient()->captureMessage($message, $level, $options);
    }

    /**
     * Set user context for the current request.
     *
     * @param array{id?: string, email?: string, username?: string} $user
     */
    public static function setUser(array $user): void
    {
        self::getClient()->setUser($user);
    }

    /**
     * Set a tag for the current request.
     *
     * Tags are attached as attributes on all subsequent spans.
     *
     * @param string $key Tag key
     * @param string $value Tag value
     */
    public static function setTag(string $key, string $value): void
    {
        self::getClient()->setTag($key, $value);
    }

    /**
     * Record a custom infrastructure metric.
     *
     * @param string $metricName Metric name using dot notation (e.g., 'custom.queue_size')
     * @param float|int $value Numeric value
     * @param array<string, mixed> $tags Optional additional tags
     */
    public static function recordMetric(string $metricName, float|int $value, array $tags = []): void
    {
        self::getClient()->recordMetric($metricName, $value, $tags);
    }

    /**
     * Log a structured message.
     *
     * @param string $level Log level (debug, info, warn, error, fatal)
     * @param string $message Log message
     * @param array<string, mixed> $context Additional context data
     */
    public static function log(string $level, string $message, array $context = []): void
    {
        self::getClient()->log($level, $message, $context);
    }

    /**
     * Get the currently active span.
     *
     * @return Span|null The active span, or null if none
     */
    public static function getActiveSpan(): ?Span
    {
        return Context::getActiveSpan();
    }

    /**
     * Get the current trace ID.
     *
     * @return string|null The trace ID, or null if not in a traced context
     */
    public static function getTraceId(): ?string
    {
        return Context::getTraceId();
    }

    /**
     * Manually flush all pending data to the server.
     */
    public static function flush(): void
    {
        self::getClient()->flush();
    }

    /**
     * Shut down the SDK: flush remaining data and reset state.
     */
    public static function close(): void
    {
        self::getClient()->close();
        self::$client = null;
    }
}
