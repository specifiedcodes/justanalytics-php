<?php

declare(strict_types=1);

namespace JustAnalytics\Tests;

use JustAnalytics\Client;
use JustAnalytics\Context;
use JustAnalytics\JustAnalytics;
use JustAnalytics\Span;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the JustAnalytics static facade.
 */
class JustAnalyticsTest extends TestCase
{
    protected function setUp(): void
    {
        // Reset singleton for test isolation
        JustAnalytics::close();
        JustAnalytics::setClient(null);
        Context::reset();
    }

    protected function tearDown(): void
    {
        JustAnalytics::close();
        JustAnalytics::setClient(null);
        Context::reset();
    }

    private function initSdk(array $options = []): void
    {
        JustAnalytics::init(array_merge([
            'siteId' => 'test-site',
            'apiKey' => 'ja_sk_test_key_123',
            'serviceName' => 'test-service',
            'serverUrl' => 'http://localhost:99999',
            'timeout' => 1,
        ], $options));
    }

    public function testInitAndIsInitialized(): void
    {
        $this->assertFalse(JustAnalytics::isInitialized());

        $this->initSdk();
        $this->assertTrue(JustAnalytics::isInitialized());
    }

    public function testGetClientReturnsSingleton(): void
    {
        $client1 = JustAnalytics::getClient();
        $client2 = JustAnalytics::getClient();
        $this->assertSame($client1, $client2);
    }

    public function testSetClient(): void
    {
        $mockClient = new Client();
        JustAnalytics::setClient($mockClient);

        $this->assertSame($mockClient, JustAnalytics::getClient());
    }

    public function testStartSpanWithCallback(): void
    {
        $this->initSdk();

        $result = JustAnalytics::startSpan('test-op', Span::KIND_INTERNAL, [], function (Span $span) {
            $this->assertInstanceOf(Span::class, $span);
            return 'done';
        });

        $this->assertEquals('done', $result);
    }

    public function testStartSpanWithoutCallback(): void
    {
        $this->initSdk();

        $span = JustAnalytics::startSpan('test');
        $this->assertInstanceOf(Span::class, $span);
        $this->assertFalse($span->isEnded());

        JustAnalytics::finishSpan($span);
        $this->assertTrue($span->isEnded());
    }

    public function testStartSpanNesting(): void
    {
        $this->initSdk();

        JustAnalytics::startSpan('parent', Span::KIND_SERVER, [], function (Span $parent) {
            JustAnalytics::startSpan('child', Span::KIND_INTERNAL, [], function (Span $child) use ($parent) {
                $this->assertEquals($parent->traceId, $child->traceId);
                $this->assertEquals($parent->id, $child->parentSpanId);
            });
        });
    }

    public function testCaptureException(): void
    {
        $this->initSdk();

        $eventId = JustAnalytics::captureException(
            new \RuntimeException('Test error'),
            ['tags' => ['module' => 'test']],
        );

        $this->assertMatchesRegularExpression('/^[0-9a-f]{24}$/', $eventId);
    }

    public function testCaptureMessage(): void
    {
        $this->initSdk();

        $eventId = JustAnalytics::captureMessage('Test message', 'warning');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{24}$/', $eventId);
    }

    public function testSetUser(): void
    {
        $this->initSdk();

        JustAnalytics::setUser(['id' => 'user-123', 'email' => 'test@example.com']);
        $this->assertEquals(['id' => 'user-123', 'email' => 'test@example.com'], Context::getUser());
    }

    public function testSetTag(): void
    {
        $this->initSdk();

        JustAnalytics::setTag('feature', 'checkout');
        JustAnalytics::setTag('region', 'us-east');

        $tags = Context::getTags();
        $this->assertEquals('checkout', $tags['feature']);
        $this->assertEquals('us-east', $tags['region']);
    }

    public function testGetActiveSpan(): void
    {
        $this->initSdk();

        // No active span outside of startSpan
        $this->assertNull(JustAnalytics::getActiveSpan());

        JustAnalytics::startSpan('test', Span::KIND_INTERNAL, [], function (Span $span) {
            $active = JustAnalytics::getActiveSpan();
            $this->assertNotNull($active);
            $this->assertEquals($span->id, $active->id);
        });
    }

    public function testGetTraceId(): void
    {
        $this->initSdk();

        // No trace ID outside of span
        $this->assertNull(JustAnalytics::getTraceId());

        JustAnalytics::startSpan('test', Span::KIND_INTERNAL, [], function (Span $span) {
            $traceId = JustAnalytics::getTraceId();
            $this->assertNotNull($traceId);
            $this->assertEquals($span->traceId, $traceId);
        });
    }

    public function testRecordMetric(): void
    {
        $this->initSdk();

        // Should not throw
        JustAnalytics::recordMetric('custom.queue_size', 42, ['queue' => 'emails']);
    }

    public function testLog(): void
    {
        $this->initSdk();

        // Should not throw
        JustAnalytics::log('info', 'Test log message', ['key' => 'value']);
    }

    public function testFlush(): void
    {
        $this->initSdk();
        JustAnalytics::captureMessage('test');

        // Should not throw
        JustAnalytics::flush();
    }

    public function testClose(): void
    {
        $this->initSdk();
        $this->assertTrue(JustAnalytics::isInitialized());

        JustAnalytics::close();
        $this->assertFalse(JustAnalytics::isInitialized());
    }

    public function testCloseResetsClient(): void
    {
        $this->initSdk();
        $firstClient = JustAnalytics::getClient();

        JustAnalytics::close();

        // After close, getClient returns a new instance
        $secondClient = JustAnalytics::getClient();
        $this->assertNotSame($firstClient, $secondClient);
    }

    public function testOperationsBeforeInitDontCrash(): void
    {
        // None of these should throw when SDK is not initialized
        $this->assertEquals('', JustAnalytics::captureException(new \RuntimeException('test')));
        $this->assertEquals('', JustAnalytics::captureMessage('test'));
        JustAnalytics::setUser(['id' => 'u1']);
        JustAnalytics::setTag('key', 'value');
        JustAnalytics::recordMetric('test', 1.0);
        JustAnalytics::log('info', 'test');
        JustAnalytics::flush();

        // startSpan still works (returns dummy span)
        $result = JustAnalytics::startSpan('test', Span::KIND_INTERNAL, [], fn() => 'ok');
        $this->assertEquals('ok', $result);
    }

    public function testExceptionInSpanCallbackPropagates(): void
    {
        $this->initSdk();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Span error');

        JustAnalytics::startSpan('failing', Span::KIND_INTERNAL, [], function () {
            throw new \RuntimeException('Span error');
        });
    }
}
