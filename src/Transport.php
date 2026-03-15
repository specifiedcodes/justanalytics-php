<?php

declare(strict_types=1);

namespace JustAnalytics;

/**
 * HTTP transport for sending telemetry data to JustAnalytics ingestion endpoints.
 *
 * Buffers spans, errors, logs, and metrics in memory and flushes them at the
 * end of the PHP request lifecycle. In PHP's shared-nothing model, each request
 * has its own transport instance that flushes before the response is sent.
 *
 * Supports two flush strategies:
 * - Synchronous: flush() is called explicitly at end of request
 * - Async: register_shutdown_function() sends data after response is sent
 *
 * Wire protocol:
 * - POST /api/ingest/spans   - { spans: [...] }
 * - POST /api/ingest/errors  - individual error payloads
 * - POST /api/ingest/logs    - { logs: [...] }
 * - POST /api/ingest/metrics - { metrics: [...] }
 *
 * @package JustAnalytics
 */
final class Transport
{
    /** @var array<int, array<string, mixed>> Span buffer */
    private array $spanBuffer = [];

    /** @var array<int, array<string, mixed>> Error buffer */
    private array $errorBuffer = [];

    /** @var array<int, array<string, mixed>> Log buffer */
    private array $logBuffer = [];

    /** @var array<int, array<string, mixed>> Metric buffer */
    private array $metricBuffer = [];

    /** Whether shutdown function has been registered */
    private bool $shutdownRegistered = false;

    /**
     * Create a new Transport.
     *
     * @param Configuration $config SDK configuration
     */
    public function __construct(
        private readonly Configuration $config,
    ) {
    }

    /**
     * Enqueue a span payload for batched sending.
     *
     * @param array<string, mixed> $span Serialized span payload
     */
    public function enqueueSpan(array $span): void
    {
        $this->spanBuffer[] = $span;
        $this->ensureShutdownRegistered();

        if (count($this->spanBuffer) >= $this->config->maxBatchSize) {
            $this->flushSpans();
        }
    }

    /**
     * Enqueue an error event payload.
     *
     * @param array<string, mixed> $error Error event payload
     */
    public function enqueueError(array $error): void
    {
        $this->errorBuffer[] = $error;
        $this->ensureShutdownRegistered();
    }

    /**
     * Enqueue a log entry payload.
     *
     * @param array<string, mixed> $log Log entry payload
     */
    public function enqueueLog(array $log): void
    {
        $this->logBuffer[] = $log;
        $this->ensureShutdownRegistered();

        if (count($this->logBuffer) >= $this->config->maxBatchSize) {
            $this->flushLogs();
        }
    }

    /**
     * Enqueue a metric payload.
     *
     * @param array<string, mixed> $metric Metric data point payload
     */
    public function enqueueMetric(array $metric): void
    {
        $this->metricBuffer[] = $metric;
        $this->ensureShutdownRegistered();

        if (count($this->metricBuffer) >= $this->config->maxBatchSize) {
            $this->flushMetrics();
        }
    }

    /**
     * Flush all pending data to the server.
     *
     * Called at end of request lifecycle or manually.
     */
    public function flush(): void
    {
        $this->flushSpans();
        $this->flushErrors();
        $this->flushLogs();
        $this->flushMetrics();
    }

    /**
     * Get the number of pending spans.
     *
     * @return int
     */
    public function pendingSpanCount(): int
    {
        return count($this->spanBuffer);
    }

    /**
     * Get the number of pending errors.
     *
     * @return int
     */
    public function pendingErrorCount(): int
    {
        return count($this->errorBuffer);
    }

    /**
     * Get the number of pending logs.
     *
     * @return int
     */
    public function pendingLogCount(): int
    {
        return count($this->logBuffer);
    }

    /**
     * Get the number of pending metrics.
     *
     * @return int
     */
    public function pendingMetricCount(): int
    {
        return count($this->metricBuffer);
    }

    /**
     * Register shutdown function if async mode and not already registered.
     */
    private function ensureShutdownRegistered(): void
    {
        if ($this->config->async && !$this->shutdownRegistered) {
            $this->shutdownRegistered = true;
            register_shutdown_function([$this, 'flush']);
        }
    }

    /**
     * Flush all pending span payloads to POST /api/ingest/spans.
     */
    private function flushSpans(): void
    {
        if (empty($this->spanBuffer)) {
            return;
        }

        $batch = $this->spanBuffer;
        $this->spanBuffer = [];

        $this->sendRequest('/api/ingest/spans', ['spans' => $batch]);
    }

    /**
     * Flush all pending error payloads to POST /api/ingest/errors.
     *
     * Each error is sent individually (matching Node.js SDK behavior).
     */
    private function flushErrors(): void
    {
        if (empty($this->errorBuffer)) {
            return;
        }

        $batch = $this->errorBuffer;
        $this->errorBuffer = [];

        foreach ($batch as $error) {
            $this->sendRequest('/api/ingest/errors', $error);
        }
    }

    /**
     * Flush all pending log payloads to POST /api/ingest/logs.
     */
    private function flushLogs(): void
    {
        if (empty($this->logBuffer)) {
            return;
        }

        $batch = $this->logBuffer;
        $this->logBuffer = [];

        $this->sendRequest('/api/ingest/logs', ['logs' => $batch]);
    }

    /**
     * Flush all pending metric payloads to POST /api/ingest/metrics.
     */
    private function flushMetrics(): void
    {
        if (empty($this->metricBuffer)) {
            return;
        }

        $batch = $this->metricBuffer;
        $this->metricBuffer = [];

        $this->sendRequest('/api/ingest/metrics', ['metrics' => $batch]);
    }

    /**
     * Send an HTTP POST request to the JustAnalytics server.
     *
     * Uses cURL for maximum compatibility. Never throws exceptions --
     * errors are logged in debug mode and silently dropped otherwise.
     *
     * @param string $path API endpoint path (e.g., "/api/ingest/spans")
     * @param array<string, mixed> $payload Request body
     */
    private function sendRequest(string $path, array $payload): void
    {
        try {
            $url = rtrim($this->config->serverUrl, '/') . $path;
            $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

            $ch = curl_init($url);
            if ($ch === false) {
                $this->debugLog("Failed to initialize cURL for {$path}");
                return;
            }

            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $this->config->timeout,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'Authorization: Bearer ' . $this->config->apiKey,
                    'X-Site-ID: ' . $this->config->siteId,
                    'User-Agent: ' . $this->config->getUserAgent(),
                ],
            ]);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);

            if ($error !== '') {
                $this->debugLog("cURL error on {$path}: {$error}");
                return;
            }

            if ($httpCode >= 200 && $httpCode < 300) {
                $this->debugLog("Successfully sent to {$path} (HTTP {$httpCode})");
            } elseif ($httpCode === 429) {
                $this->debugLog("Rate limited (429) on {$path}. Data dropped.");
            } else {
                $this->debugLog("Failed to send to {$path}: HTTP {$httpCode}. Response: {$response}");
            }
        } catch (\Throwable $e) {
            $this->debugLog("Exception sending to {$path}: " . $e->getMessage());
        }
    }

    /**
     * Log a debug message if debug mode is enabled.
     *
     * @param string $message Debug message
     */
    private function debugLog(string $message): void
    {
        if ($this->config->debug) {
            error_log("[JustAnalytics] {$message}");
        }
    }
}
