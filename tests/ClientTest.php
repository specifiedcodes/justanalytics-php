<?php

declare(strict_types=1);

namespace JustAnalytics\Tests;

use JustAnalytics\Client;
use JustAnalytics\Context;
use JustAnalytics\Span;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the Client class.
 */
class ClientTest extends TestCase
{
    private function createClient(array $options = []): Client
    {
        $client = new Client();
        $client->init(array_merge([
            'siteId' => 'test-site',
            'apiKey' => 'ja_sk_test_key_123',
            'serviceName' => 'test-service',
            'serverUrl' => 'http://localhost:99999',
            'timeout' => 1,
        ], $options));
        return $client;
    }

    protected function tearDown(): void
    {
        Context::reset();
    }

    public function testInitSucceeds(): void
    {
        $client = $this->createClient();
        $this->assertTrue($client->isInitialized());
    }

    public function testInitRequiresSiteId(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('siteId');

        $client = new Client();
        $client->init(['apiKey' => 'key', 'serviceName' => 'svc']);
    }

    public function testInitRequiresApiKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('apiKey');

        $client = new Client();
        $client->init(['siteId' => 'site', 'serviceName' => 'svc']);
    }

    public function testInitRequiresServiceName(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('serviceName');

        $client = new Client();
        $client->init(['siteId' => 'site', 'apiKey' => 'key']);
    }

    public function testDoubleInitIsIgnored(): void
    {
        $client = $this->createClient();
        // Should not throw, just warn
        @$client->init([
            'siteId' => 'other',
            'apiKey' => 'ja_sk_other',
            'serviceName' => 'other',
        ]);

        $this->assertTrue($client->isInitialized());
        $this->assertEquals('test-site', $client->getConfig()->siteId);
    }

    public function testStartSpanWithCallback(): void
    {
        $client = $this->createClient();

        $result = $client->startSpan('test-op', Span::KIND_INTERNAL, [], function (Span $span) {
            $span->setAttribute('key', 'value');
            return 42;
        });

        $this->assertEquals(42, $result);
    }

    public function testStartSpanSetsParentChild(): void
    {
        $client = $this->createClient();

        $client->startSpan('parent', Span::KIND_SERVER, [], function (Span $parentSpan) use ($client) {
            $client->startSpan('child', Span::KIND_INTERNAL, [], function (Span $childSpan) use ($parentSpan) {
                $this->assertEquals($parentSpan->traceId, $childSpan->traceId);
                $this->assertEquals($parentSpan->id, $childSpan->parentSpanId);
            });
        });
    }

    public function testStartSpanCapturesException(): void
    {
        $client = $this->createClient();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Test error');

        $client->startSpan('failing', Span::KIND_INTERNAL, [], function (Span $span) {
            throw new \RuntimeException('Test error');
        });
    }

    public function testStartSpanWithoutCallback(): void
    {
        $client = $this->createClient();

        $span = $client->startSpan('manual-span');
        $this->assertInstanceOf(Span::class, $span);
        $this->assertFalse($span->isEnded());

        $client->finishSpan($span);
        $this->assertTrue($span->isEnded());
    }

    public function testStartSpanWhenDisabledReturnsDummy(): void
    {
        $client = new Client();
        $client->init([
            'siteId' => 'test-site',
            'apiKey' => 'ja_sk_test',
            'serviceName' => 'test',
            'enabled' => false,
        ]);

        $result = $client->startSpan('test', Span::KIND_INTERNAL, [], function (Span $span) {
            return 'result';
        });

        $this->assertEquals('result', $result);
    }

    public function testStartSpanMergesContextTags(): void
    {
        $client = $this->createClient();

        $client->setTag('global', 'tag');

        $client->startSpan('test', Span::KIND_INTERNAL, ['local' => 'attr'], function (Span $span) {
            $attrs = $span->getAttributes();
            $this->assertEquals('tag', $attrs['global']);
            $this->assertEquals('attr', $attrs['local']);
        });
    }

    public function testStartSpanAddsEnvironmentAndRelease(): void
    {
        $client = new Client();
        $client->init([
            'siteId' => 'test-site',
            'apiKey' => 'ja_sk_test',
            'serviceName' => 'test',
            'environment' => 'staging',
            'release' => '1.2.3',
            'serverUrl' => 'http://localhost:99999',
        ]);

        $client->startSpan('test', Span::KIND_INTERNAL, [], function (Span $span) {
            $attrs = $span->getAttributes();
            $this->assertEquals('staging', $attrs['environment']);
            $this->assertEquals('1.2.3', $attrs['release']);
        });
    }

    public function testCaptureException(): void
    {
        $client = $this->createClient();

        $eventId = $client->captureException(new \RuntimeException('Test error'), [
            'tags' => ['module' => 'payments'],
            'extra' => ['order_id' => '123'],
        ]);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{24}$/', $eventId);
    }

    public function testCaptureExceptionWhenDisabledReturnsEmpty(): void
    {
        $client = new Client();
        $client->init([
            'siteId' => 'test-site',
            'apiKey' => 'ja_sk_test',
            'serviceName' => 'test',
            'enabled' => false,
        ]);

        $eventId = $client->captureException(new \RuntimeException('Test'));
        $this->assertEquals('', $eventId);
    }

    public function testCaptureExceptionWhenNotInitializedReturnsEmpty(): void
    {
        $client = new Client();
        $eventId = $client->captureException(new \RuntimeException('Test'));
        $this->assertEquals('', $eventId);
    }

    public function testCaptureMessage(): void
    {
        $client = $this->createClient();

        $eventId = $client->captureMessage('Rate limit exceeded', 'warning', [
            'tags' => ['user_id' => 'u123'],
        ]);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{24}$/', $eventId);
    }

    public function testCaptureMessageWhenDisabledReturnsEmpty(): void
    {
        $client = new Client();
        $client->init([
            'siteId' => 'test-site',
            'apiKey' => 'ja_sk_test',
            'serviceName' => 'test',
            'enabled' => false,
        ]);

        $eventId = $client->captureMessage('Test');
        $this->assertEquals('', $eventId);
    }

    public function testSetUser(): void
    {
        $client = $this->createClient();
        $client->setUser(['id' => 'user-123', 'email' => 'alice@example.com']);

        $this->assertEquals(['id' => 'user-123', 'email' => 'alice@example.com'], Context::getUser());
    }

    public function testSetUserWhenDisabledIsNoOp(): void
    {
        $client = new Client();
        $client->init([
            'siteId' => 'test',
            'apiKey' => 'ja_sk_test',
            'serviceName' => 'test',
            'enabled' => false,
        ]);

        $client->setUser(['id' => 'u1']);
        $this->assertNull(Context::getUser());
    }

    public function testSetTag(): void
    {
        $client = $this->createClient();
        $client->setTag('feature', 'checkout');

        $this->assertEquals(['feature' => 'checkout'], Context::getTags());
    }

    public function testSetTagWhenDisabledIsNoOp(): void
    {
        $client = new Client();
        $client->init([
            'siteId' => 'test',
            'apiKey' => 'ja_sk_test',
            'serviceName' => 'test',
            'enabled' => false,
        ]);

        $client->setTag('key', 'value');
        $this->assertEmpty(Context::getTags());
    }

    public function testRecordMetric(): void
    {
        $client = $this->createClient();

        // Should not throw
        $client->recordMetric('custom.queue_size', 42, ['queue' => 'emails']);

        $transport = $client->getTransport();
        $this->assertNotNull($transport);
        $this->assertEquals(1, $transport->pendingMetricCount());
    }

    public function testRecordMetricWhenDisabledIsNoOp(): void
    {
        $client = new Client();
        $client->init([
            'siteId' => 'test',
            'apiKey' => 'ja_sk_test',
            'serviceName' => 'test',
            'enabled' => false,
        ]);

        $client->recordMetric('test', 1.0);
        // No transport, no crash
    }

    public function testLog(): void
    {
        $client = $this->createClient();

        $client->log('info', 'User logged in', ['userId' => 'u123']);

        $transport = $client->getTransport();
        $this->assertNotNull($transport);
        $this->assertEquals(1, $transport->pendingLogCount());
    }

    public function testLogWhenDisabledIsNoOp(): void
    {
        $client = new Client();
        $client->init([
            'siteId' => 'test',
            'apiKey' => 'ja_sk_test',
            'serviceName' => 'test',
            'enabled' => false,
        ]);

        $client->log('info', 'test');
        // No crash
    }

    public function testClose(): void
    {
        $client = $this->createClient();
        $this->assertTrue($client->isInitialized());

        $client->close();
        $this->assertFalse($client->isInitialized());
        $this->assertNull($client->getConfig());
        $this->assertNull($client->getTransport());
    }

    public function testCloseWhenNotInitializedIsNoOp(): void
    {
        $client = new Client();
        $client->close(); // Should not throw
        $this->assertFalse($client->isInitialized());
    }

    public function testFlush(): void
    {
        $client = $this->createClient();
        $client->captureMessage('test');

        // Should not throw
        $client->flush();

        // Buffer should be cleared after flush
        $this->assertEquals(0, $client->getTransport()->pendingErrorCount());
    }

    public function testGetConfig(): void
    {
        $client = $this->createClient(['environment' => 'test-env']);

        $config = $client->getConfig();
        $this->assertNotNull($config);
        $this->assertEquals('test-site', $config->siteId);
        $this->assertEquals('test-env', $config->environment);
    }

    public function testCaptureExceptionWithCauseChain(): void
    {
        $client = $this->createClient();

        $root = new \RuntimeException('Root cause');
        $middle = new \LogicException('Middle error', 0, $root);
        $top = new \InvalidArgumentException('Top error', 0, $middle);

        $eventId = $client->captureException($top);
        $this->assertNotEmpty($eventId);
    }

    public function testCaptureExceptionAttachesTraceContext(): void
    {
        $client = $this->createClient();

        $client->startSpan('parent', Span::KIND_SERVER, [], function (Span $span) use ($client) {
            $eventId = $client->captureException(new \RuntimeException('Error in span'));
            $this->assertNotEmpty($eventId);
        });
    }

    public function testCaptureExceptionAttachesUserContext(): void
    {
        $client = $this->createClient();
        $client->setUser(['id' => 'user-123']);

        $eventId = $client->captureException(new \RuntimeException('Error with user'));
        $this->assertNotEmpty($eventId);
    }
}
