<?php

declare(strict_types=1);

namespace JustAnalytics\Tests\Integrations\Laravel;

use JustAnalytics\Context;
use JustAnalytics\Integrations\Laravel\JustAnalyticsMiddleware;
use JustAnalytics\JustAnalytics;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the Laravel JustAnalyticsMiddleware.
 *
 * Note: These tests verify the middleware class structure.
 * Full integration tests would require Illuminate\Http components.
 */
class MiddlewareTest extends TestCase
{
    protected function setUp(): void
    {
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

    public function testMiddlewareClassExists(): void
    {
        $this->assertTrue(class_exists(JustAnalyticsMiddleware::class));
    }

    public function testMiddlewareHasHandleMethod(): void
    {
        $reflection = new \ReflectionClass(JustAnalyticsMiddleware::class);
        $this->assertTrue($reflection->hasMethod('handle'));
    }

    public function testHandleMethodSignature(): void
    {
        $reflection = new \ReflectionClass(JustAnalyticsMiddleware::class);
        $method = $reflection->getMethod('handle');

        $params = $method->getParameters();
        $this->assertCount(2, $params);

        $this->assertEquals('request', $params[0]->getName());
        $this->assertEquals('next', $params[1]->getName());
    }

    public function testMiddlewareCanBeInstantiated(): void
    {
        $middleware = new JustAnalyticsMiddleware();
        $this->assertInstanceOf(JustAnalyticsMiddleware::class, $middleware);
    }

    public function testHandleReturnsNextResponseWhenNotInitialized(): void
    {
        // Create a mock request
        $request = $this->createMock(\Illuminate\Http\Request::class);
        $expectedResponse = new \stdClass();

        $middleware = new JustAnalyticsMiddleware();
        $result = $middleware->handle($request, function ($req) use ($expectedResponse) {
            return $expectedResponse;
        });

        $this->assertSame($expectedResponse, $result);
    }
}
