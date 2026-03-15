<?php

declare(strict_types=1);

namespace JustAnalytics\Tests\Integrations\Guzzle;

use JustAnalytics\Context;
use JustAnalytics\Integrations\Guzzle\GuzzleMiddleware;
use JustAnalytics\JustAnalytics;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the Guzzle middleware.
 */
class GuzzleMiddlewareTest extends TestCase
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
        $this->assertTrue(class_exists(GuzzleMiddleware::class));
    }

    public function testCreateReturnsCallable(): void
    {
        $middleware = GuzzleMiddleware::create();
        $this->assertIsCallable($middleware);
    }

    public function testCreateWithIgnoreUrls(): void
    {
        $middleware = GuzzleMiddleware::create(['/custom-health']);
        $this->assertIsCallable($middleware);
    }

    public function testMiddlewareCanBeInstantiated(): void
    {
        $middleware = new GuzzleMiddleware();
        $this->assertInstanceOf(GuzzleMiddleware::class, $middleware);
    }

    public function testMiddlewareWithCustomIgnoreUrls(): void
    {
        $middleware = new GuzzleMiddleware(['/custom', '/internal']);
        $this->assertInstanceOf(GuzzleMiddleware::class, $middleware);
    }

    public function testInvokeReturnsCallable(): void
    {
        $middleware = new GuzzleMiddleware();
        $handler = function () {};

        $wrapped = $middleware($handler);
        $this->assertIsCallable($wrapped);
    }

    public function testShouldIgnoreDefaultPatterns(): void
    {
        // Use reflection to test the private shouldIgnore method
        $middleware = new GuzzleMiddleware();
        $reflection = new \ReflectionClass($middleware);
        $method = $reflection->getMethod('shouldIgnore');
        $method->setAccessible(true);

        $this->assertTrue($method->invoke($middleware, 'https://example.com/health'));
        $this->assertTrue($method->invoke($middleware, 'https://example.com/ready'));
        $this->assertTrue($method->invoke($middleware, 'https://example.com/live'));
        $this->assertTrue($method->invoke($middleware, 'https://example.com/favicon.ico'));
        $this->assertTrue($method->invoke($middleware, 'https://justanalytics.up.railway.app/api/ingest/spans'));
    }

    public function testShouldNotIgnoreNormalUrls(): void
    {
        $middleware = new GuzzleMiddleware();
        $reflection = new \ReflectionClass($middleware);
        $method = $reflection->getMethod('shouldIgnore');
        $method->setAccessible(true);

        $this->assertFalse($method->invoke($middleware, 'https://api.example.com/users'));
        $this->assertFalse($method->invoke($middleware, 'https://api.example.com/orders/123'));
    }

    public function testShouldIgnoreCustomPatterns(): void
    {
        $middleware = new GuzzleMiddleware(['/internal-api']);
        $reflection = new \ReflectionClass($middleware);
        $method = $reflection->getMethod('shouldIgnore');
        $method->setAccessible(true);

        $this->assertTrue($method->invoke($middleware, 'https://example.com/internal-api/data'));
        $this->assertFalse($method->invoke($middleware, 'https://api.example.com/external'));
    }
}
