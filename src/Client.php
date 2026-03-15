<?php

declare(strict_types=1);

namespace JustAnalytics;

/**
 * Core Client class that manages SDK lifecycle, span creation, error capture,
 * context propagation, and batched transport.
 *
 * The Client is the central orchestrator:
 * - Validates and stores configuration from init()
 * - Creates spans via startSpan() and manages the context stack
 * - Captures errors via captureException() and captureMessage()
 * - Manages the Transport for end-of-request flushing
 *
 * @package JustAnalytics
 */
final class Client
{
    private ?Configuration $config = null;
    private ?Transport $transport = null;
    private bool $initialized = false;

    /**
     * Initialize the SDK with the given options.
     *
     * Must be called before any other method. Can only be called once;
     * subsequent calls trigger a warning and are ignored.
     *
     * @param array<string, mixed> $options SDK configuration options
     * @throws \InvalidArgumentException If required fields are missing
     */
    public function init(array $options): void
    {
        if ($this->initialized) {
            trigger_error('[JustAnalytics] Warning: init() already called. Ignoring.', E_USER_WARNING);
            return;
        }

        $this->config = new Configuration($options);

        if ($this->config->debug) {
            $keyPrefix = substr($this->config->apiKey, 0, 10);
            error_log(sprintf(
                '[JustAnalytics] Initializing SDK: service=%s, server=%s, apiKey=%s..., enabled=%s',
                $this->config->serviceName,
                $this->config->serverUrl,
                $keyPrefix,
                $this->config->enabled ? 'true' : 'false',
            ));
        }

        if ($this->config->enabled) {
            $this->transport = new Transport($this->config);
        }

        Context::reset();
        $this->initialized = true;
    }

    /**
     * Whether init() has been called successfully.
     *
     * @return bool
     */
    public function isInitialized(): bool
    {
        return $this->initialized;
    }

    /**
     * Get the SDK configuration.
     *
     * @return Configuration|null
     */
    public function getConfig(): ?Configuration
    {
        return $this->config;
    }

    /**
     * Get the transport instance.
     *
     * @return Transport|null
     */
    public function getTransport(): ?Transport
    {
        return $this->transport;
    }

    /**
     * Create a new span and optionally execute a callback within it.
     *
     * When a callback is provided, the span is automatically ended when the
     * callback completes (or throws). The span is pushed onto the context
     * stack for the duration of the callback.
     *
     * When no callback is provided, the span is returned and must be ended
     * manually. The span is still pushed onto the context stack.
     *
     * @param string $name Operation name
     * @param string $op Span kind (client, server, internal, etc.)
     * @param array<string, mixed> $attributes Initial attributes
     * @param callable|null $callback Optional callback to execute within the span
     * @return Span|mixed The span (no callback) or the callback's return value
     */
    public function startSpan(
        string $name,
        string $op = Span::KIND_INTERNAL,
        array $attributes = [],
        ?callable $callback = null,
    ): mixed {
        if (!$this->initialized || !$this->config?->enabled) {
            $dummySpan = new Span(
                operationName: $name,
                serviceName: 'unknown',
                kind: $op,
            );
            if ($callback !== null) {
                return $callback($dummySpan);
            }
            return $dummySpan;
        }

        // Determine parent span and trace ID
        $parentSpan = Context::getActiveSpan();
        $traceId = $parentSpan?->traceId ?? Context::getTraceId() ?? TraceContext::generateTraceId();
        $parentSpanId = $parentSpan?->id;

        // Merge context tags into attributes
        $mergedAttributes = array_merge(Context::getTags(), $attributes);

        // Add environment and release
        if ($this->config->environment !== null) {
            $mergedAttributes['environment'] = $this->config->environment;
        }
        if ($this->config->release !== null) {
            $mergedAttributes['release'] = $this->config->release;
        }

        $span = new Span(
            operationName: $name,
            serviceName: $this->config->serviceName,
            kind: $op,
            traceId: $traceId,
            parentSpanId: $parentSpanId,
            attributes: $mergedAttributes,
        );

        Context::pushSpan($span);

        if ($callback === null) {
            return $span;
        }

        try {
            $result = $callback($span);

            if (!$span->isEnded()) {
                $span->end();
                $this->enqueueSpan($span);
            }

            return $result;
        } catch (\Throwable $e) {
            if (!$span->isEnded()) {
                $span->setStatus(Span::STATUS_ERROR, $e->getMessage());
                $span->end();
                $this->enqueueSpan($span);
            }
            throw $e;
        } finally {
            Context::popSpan();
        }
    }

    /**
     * Finish a manually-started span and enqueue it for transport.
     *
     * Call this after JustAnalytics::startSpan() when not using a callback.
     *
     * @param Span $span The span to finish
     */
    public function finishSpan(Span $span): void
    {
        if (!$span->isEnded()) {
            $span->end();
        }
        $this->enqueueSpan($span);
        Context::popSpan();
    }

    /**
     * Capture an exception and send it to JustAnalytics.
     *
     * @param \Throwable $exception The exception to capture
     * @param array<string, mixed> $options Optional tags, extra, user, level, fingerprint
     * @return string Unique event ID, or empty string if SDK is disabled
     */
    public function captureException(\Throwable $exception, array $options = []): string
    {
        if (!$this->initialized || !$this->config?->enabled) {
            return '';
        }

        try {
            $payload = $this->buildErrorPayload($exception, $options, 'manual', true);
            $this->transport?->enqueueError($payload);
            return $payload['eventId'];
        } catch (\Throwable $e) {
            $this->debugLog('captureException() internal error: ' . $e->getMessage());
            return '';
        }
    }

    /**
     * Capture a message and send it to JustAnalytics.
     *
     * @param string $message The message string
     * @param string $level Severity level (debug, info, warning, error, fatal)
     * @param array<string, mixed> $options Optional tags, extra, user, fingerprint
     * @return string Unique event ID, or empty string if SDK is disabled
     */
    public function captureMessage(string $message, string $level = 'info', array $options = []): string
    {
        if (!$this->initialized || !$this->config?->enabled) {
            return '';
        }

        try {
            $options['level'] = $level;
            $error = new \RuntimeException($message);
            $payload = $this->buildErrorPayload($error, $options, 'manual', true);
            // Override type to 'Message' for captureMessage
            $payload['error']['type'] = 'Message';
            $payload['level'] = $level;
            $this->transport?->enqueueError($payload);
            return $payload['eventId'];
        } catch (\Throwable $e) {
            $this->debugLog('captureMessage() internal error: ' . $e->getMessage());
            return '';
        }
    }

    /**
     * Set user context for the current request.
     *
     * @param array{id?: string, email?: string, username?: string} $user
     */
    public function setUser(array $user): void
    {
        if (!$this->initialized || !$this->config?->enabled) {
            return;
        }
        Context::setUser($user);
    }

    /**
     * Set a tag for the current request.
     *
     * @param string $key Tag key
     * @param string $value Tag value
     */
    public function setTag(string $key, string $value): void
    {
        if (!$this->initialized || !$this->config?->enabled) {
            return;
        }
        Context::setTag($key, $value);
    }

    /**
     * Record a custom infrastructure metric.
     *
     * @param string $metricName Metric name using dot notation
     * @param float|int $value Numeric value
     * @param array<string, mixed> $tags Optional additional tags
     */
    public function recordMetric(string $metricName, float|int $value, array $tags = []): void
    {
        if (!$this->initialized || !$this->config?->enabled) {
            return;
        }

        $payload = [
            'metricName' => $metricName,
            'value' => $value,
            'serviceName' => $this->config->serviceName,
            'timestamp' => (new \DateTimeImmutable())->format('Y-m-d\TH:i:s.u\Z'),
            'tags' => array_merge(
                ['hostname' => gethostname() ?: 'unknown'],
                $this->config->environment !== null ? ['environment' => $this->config->environment] : [],
                $tags,
            ),
        ];

        $this->transport?->enqueueMetric($payload);
    }

    /**
     * Log a structured message to JustAnalytics.
     *
     * @param string $level Log level (debug, info, warn, error, fatal)
     * @param string $message Log message
     * @param array<string, mixed> $context Additional context data
     */
    public function log(string $level, string $message, array $context = []): void
    {
        if (!$this->initialized || !$this->config?->enabled) {
            return;
        }

        $activeSpan = Context::getActiveSpan();
        $traceId = $activeSpan?->traceId ?? Context::getTraceId();
        $spanId = $activeSpan?->id;

        $payload = [
            'level' => $level,
            'message' => $message,
            'serviceName' => $this->config->serviceName,
            'timestamp' => (new \DateTimeImmutable())->format('Y-m-d\TH:i:s.u\Z'),
            'traceId' => $traceId,
            'spanId' => $spanId,
            'attributes' => array_merge(
                $this->config->environment !== null ? ['environment' => $this->config->environment] : [],
                $this->config->release !== null ? ['release' => $this->config->release] : [],
                $context,
            ),
        ];

        $this->transport?->enqueueLog($payload);
    }

    /**
     * Manually flush all pending data to the server.
     */
    public function flush(): void
    {
        $this->transport?->flush();
    }

    /**
     * Shut down the SDK: flush remaining data and reset state.
     */
    public function close(): void
    {
        if (!$this->initialized) {
            return;
        }

        $this->debugLog('Closing SDK...');
        $this->flush();

        Context::reset();
        $this->transport = null;
        $this->config = null;
        $this->initialized = false;

        $this->debugLog('SDK closed.');
    }

    /**
     * Enqueue a span for transport.
     *
     * @param Span $span The span to enqueue
     */
    private function enqueueSpan(Span $span): void
    {
        $this->transport?->enqueueSpan($span->toArray());
    }

    /**
     * Build a complete error payload matching the POST /api/ingest/errors schema.
     *
     * @param \Throwable $error The error to serialize
     * @param array<string, mixed> $options Capture options
     * @param string $mechanismType How the error was captured
     * @param bool $handled Whether the error was handled
     * @return array<string, mixed> Error payload
     */
    private function buildErrorPayload(
        \Throwable $error,
        array $options,
        string $mechanismType,
        bool $handled,
    ): array {
        // Get trace context
        $activeSpan = Context::getActiveSpan();
        $traceId = $activeSpan?->traceId ?? Context::getTraceId();
        $spanId = $activeSpan?->id;

        // Get user context (options override context)
        $user = $options['user'] ?? Context::getUser();

        // Merge context tags with option tags
        $contextTags = Context::getTags();
        $mergedTags = array_merge($contextTags, $options['tags'] ?? []);

        // Build cause chain
        $extra = $options['extra'] ?? [];
        $causeChain = $this->extractCauseChain($error, 3);
        if (!empty($causeChain)) {
            $extra['error.cause'] = $causeChain;
        }

        $level = $options['level'] ?? 'error';
        $eventId = TraceContext::generateEventId();

        return [
            'eventId' => $eventId,
            'timestamp' => (new \DateTimeImmutable())->format('Y-m-d\TH:i:s.u\Z'),
            'error' => [
                'message' => $error->getMessage() ?: (string) $error,
                'type' => (new \ReflectionClass($error))->getShortName(),
                'stack' => $error->getTraceAsString() ?: null,
            ],
            'level' => $level,
            'mechanism' => [
                'type' => $mechanismType,
                'handled' => $handled,
            ],
            'context' => [
                'serviceName' => $this->config?->serviceName ?? 'unknown',
                'environment' => $this->config?->environment,
                'release' => $this->config?->release,
                // Server validates runtime as z.literal('node') and expects nodeVersion.
                // We send 'node' for wire compatibility; PHP version is in the User-Agent
                // and in extra attributes. A future server update should accept 'php'.
                'runtime' => 'node',
                'nodeVersion' => 'php/' . PHP_VERSION,
            ],
            'trace' => $traceId !== null ? [
                'traceId' => $traceId,
                'spanId' => $spanId,
            ] : null,
            'user' => !empty($user) ? $user : null,
            'tags' => !empty($mergedTags) ? $mergedTags : null,
            'extra' => !empty($extra) ? $extra : null,
            'fingerprint' => $options['fingerprint'] ?? null,
        ];
    }

    /**
     * Extract the cause chain from a Throwable, up to maxDepth levels.
     *
     * @param \Throwable $error The root error
     * @param int $maxDepth Maximum depth to traverse
     * @return array<int, array<string, mixed>> Serialized cause chain
     */
    private function extractCauseChain(\Throwable $error, int $maxDepth): array
    {
        $chain = [];
        $current = $error->getPrevious();

        for ($i = 0; $i < $maxDepth && $current !== null; $i++) {
            $chain[] = [
                'message' => $current->getMessage(),
                'type' => (new \ReflectionClass($current))->getShortName(),
                'stack' => $current->getTraceAsString() ?: null,
            ];
            $current = $current->getPrevious();
        }

        return $chain;
    }

    /**
     * Log a debug message if debug mode is enabled.
     *
     * @param string $message Debug message
     */
    private function debugLog(string $message): void
    {
        if ($this->config?->debug) {
            error_log("[JustAnalytics] {$message}");
        }
    }
}
