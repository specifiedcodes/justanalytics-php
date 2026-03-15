<?php

declare(strict_types=1);

namespace JustAnalytics\Tests;

use JustAnalytics\Context;
use JustAnalytics\Span;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the Context class.
 */
class ContextTest extends TestCase
{
    protected function setUp(): void
    {
        Context::reset();
    }

    protected function tearDown(): void
    {
        Context::reset();
    }

    public function testResetClearsAllState(): void
    {
        Context::setTraceId('abc123');
        Context::setUser(['id' => 'u1']);
        Context::setTag('key', 'value');

        $span = new Span(operationName: 'test', serviceName: 'test');
        Context::pushSpan($span);

        Context::reset();

        $this->assertNull(Context::getActiveSpan());
        $this->assertNull(Context::getTraceId());
        $this->assertNull(Context::getUser());
        $this->assertEmpty(Context::getTags());
    }

    public function testPushAndPopSpan(): void
    {
        $span1 = new Span(operationName: 'span1', serviceName: 'test');
        $span2 = new Span(operationName: 'span2', serviceName: 'test');

        Context::pushSpan($span1);
        $this->assertSame($span1, Context::getActiveSpan());

        Context::pushSpan($span2);
        $this->assertSame($span2, Context::getActiveSpan());

        $popped = Context::popSpan();
        $this->assertSame($span2, $popped);
        $this->assertSame($span1, Context::getActiveSpan());

        $popped = Context::popSpan();
        $this->assertSame($span1, $popped);
        $this->assertNull(Context::getActiveSpan());
    }

    public function testPopSpanReturnsNullWhenEmpty(): void
    {
        $this->assertNull(Context::popSpan());
    }

    public function testGetActiveSpanReturnsNullWhenEmpty(): void
    {
        $this->assertNull(Context::getActiveSpan());
    }

    public function testSetAndGetTraceId(): void
    {
        Context::setTraceId('a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6');
        $this->assertEquals('a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6', Context::getTraceId());
    }

    public function testGetTraceIdPrefersActiveSpan(): void
    {
        Context::setTraceId('explicit-trace-id-00000000000000');

        $span = new Span(
            operationName: 'test',
            serviceName: 'test',
            traceId: 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6',
        );
        Context::pushSpan($span);

        $this->assertEquals('a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6', Context::getTraceId());
    }

    public function testGetTraceIdFallsBackToExplicit(): void
    {
        Context::setTraceId('a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6');
        $this->assertEquals('a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6', Context::getTraceId());
    }

    public function testSetTraceIdNull(): void
    {
        Context::setTraceId('abc');
        Context::setTraceId(null);
        $this->assertNull(Context::getTraceId());
    }

    public function testSetAndGetUser(): void
    {
        $user = ['id' => 'user-123', 'email' => 'alice@example.com'];
        Context::setUser($user);

        $this->assertEquals($user, Context::getUser());
    }

    public function testSetUserNull(): void
    {
        Context::setUser(['id' => 'u1']);
        Context::setUser(null);
        $this->assertNull(Context::getUser());
    }

    public function testGetUserDefaultNull(): void
    {
        $this->assertNull(Context::getUser());
    }

    public function testSetAndGetTag(): void
    {
        Context::setTag('feature', 'checkout');
        Context::setTag('region', 'us-east');

        $tags = Context::getTags();
        $this->assertEquals('checkout', $tags['feature']);
        $this->assertEquals('us-east', $tags['region']);
    }

    public function testGetTagsDefaultEmpty(): void
    {
        $this->assertEmpty(Context::getTags());
    }

    public function testSetTagOverwritesExisting(): void
    {
        Context::setTag('key', 'value1');
        Context::setTag('key', 'value2');

        $this->assertEquals('value2', Context::getTags()['key']);
    }
}
