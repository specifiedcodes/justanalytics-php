<?php

declare(strict_types=1);

namespace JustAnalytics\Tests;

use JustAnalytics\Configuration;
use JustAnalytics\Transport;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the Transport class.
 *
 * Note: These tests verify buffer management and batch logic without making
 * actual HTTP requests (the server URL points to a non-existent host).
 */
class TransportTest extends TestCase
{
    private function createTransport(array $configOverrides = []): Transport
    {
        $config = new Configuration(array_merge([
            'siteId' => 'test-site',
            'apiKey' => 'ja_sk_test_key_123',
            'serviceName' => 'test-service',
            'serverUrl' => 'http://localhost:99999', // Non-existent to prevent actual requests
            'timeout' => 1,
            'debug' => false,
        ], $configOverrides));

        return new Transport($config);
    }

    public function testEnqueueSpanIncrementsPendingCount(): void
    {
        $transport = $this->createTransport();

        $this->assertEquals(0, $transport->pendingSpanCount());

        $transport->enqueueSpan(['id' => 'span1', 'traceId' => 'trace1']);
        $this->assertEquals(1, $transport->pendingSpanCount());

        $transport->enqueueSpan(['id' => 'span2', 'traceId' => 'trace2']);
        $this->assertEquals(2, $transport->pendingSpanCount());
    }

    public function testEnqueueErrorIncrementsPendingCount(): void
    {
        $transport = $this->createTransport();

        $this->assertEquals(0, $transport->pendingErrorCount());

        $transport->enqueueError(['eventId' => 'err1']);
        $this->assertEquals(1, $transport->pendingErrorCount());
    }

    public function testEnqueueLogIncrementsPendingCount(): void
    {
        $transport = $this->createTransport();

        $this->assertEquals(0, $transport->pendingLogCount());

        $transport->enqueueLog(['level' => 'info', 'message' => 'test']);
        $this->assertEquals(1, $transport->pendingLogCount());
    }

    public function testEnqueueMetricIncrementsPendingCount(): void
    {
        $transport = $this->createTransport();

        $this->assertEquals(0, $transport->pendingMetricCount());

        $transport->enqueueMetric(['metricName' => 'cpu.usage', 'value' => 50.0]);
        $this->assertEquals(1, $transport->pendingMetricCount());
    }

    public function testFlushClearsAllBuffers(): void
    {
        $transport = $this->createTransport();

        $transport->enqueueSpan(['id' => 'span1']);
        $transport->enqueueError(['eventId' => 'err1']);
        $transport->enqueueLog(['message' => 'log1']);
        $transport->enqueueMetric(['metricName' => 'test', 'value' => 1]);

        // Flush will attempt to send (and fail silently since server is unreachable)
        $transport->flush();

        $this->assertEquals(0, $transport->pendingSpanCount());
        $this->assertEquals(0, $transport->pendingErrorCount());
        $this->assertEquals(0, $transport->pendingLogCount());
        $this->assertEquals(0, $transport->pendingMetricCount());
    }

    public function testFlushWithEmptyBuffersDoesNothing(): void
    {
        $transport = $this->createTransport();

        // Should not throw
        $transport->flush();

        $this->assertEquals(0, $transport->pendingSpanCount());
    }

    public function testAutoFlushOnMaxBatchSizeSpans(): void
    {
        $transport = $this->createTransport(['maxBatchSize' => 3]);

        $transport->enqueueSpan(['id' => 'span1']);
        $transport->enqueueSpan(['id' => 'span2']);
        $this->assertEquals(2, $transport->pendingSpanCount());

        // Third enqueue should trigger auto-flush
        $transport->enqueueSpan(['id' => 'span3']);
        // After flush, buffer should be empty (flush clears it even if send fails)
        $this->assertEquals(0, $transport->pendingSpanCount());
    }

    public function testAutoFlushOnMaxBatchSizeLogs(): void
    {
        $transport = $this->createTransport(['maxBatchSize' => 2]);

        $transport->enqueueLog(['message' => 'log1']);
        $this->assertEquals(1, $transport->pendingLogCount());

        $transport->enqueueLog(['message' => 'log2']);
        $this->assertEquals(0, $transport->pendingLogCount());
    }

    public function testAutoFlushOnMaxBatchSizeMetrics(): void
    {
        $transport = $this->createTransport(['maxBatchSize' => 2]);

        $transport->enqueueMetric(['metricName' => 'm1', 'value' => 1]);
        $this->assertEquals(1, $transport->pendingMetricCount());

        $transport->enqueueMetric(['metricName' => 'm2', 'value' => 2]);
        $this->assertEquals(0, $transport->pendingMetricCount());
    }

    public function testMultipleFlushesAreSafe(): void
    {
        $transport = $this->createTransport();

        $transport->enqueueSpan(['id' => 'span1']);
        $transport->flush();
        $transport->flush(); // Double flush

        $this->assertEquals(0, $transport->pendingSpanCount());
    }

    public function testDebugModeDoesNotCrash(): void
    {
        $transport = $this->createTransport(['debug' => true]);

        $transport->enqueueSpan(['id' => 'span1']);
        // Flush with debug mode on should not crash
        $transport->flush();

        $this->assertEquals(0, $transport->pendingSpanCount());
    }
}
