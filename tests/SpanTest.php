<?php

declare(strict_types=1);

namespace JustAnalytics\Tests;

use JustAnalytics\Span;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the Span class.
 */
class SpanTest extends TestCase
{
    public function testConstructorSetsFields(): void
    {
        $span = new Span(
            operationName: 'test-op',
            serviceName: 'test-service',
            kind: Span::KIND_SERVER,
            traceId: 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6',
            parentSpanId: 'a1b2c3d4e5f6a7b8',
            attributes: ['key' => 'value'],
        );

        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $span->id);
        $this->assertEquals('a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6', $span->traceId);
        $this->assertEquals('a1b2c3d4e5f6a7b8', $span->parentSpanId);
        $this->assertEquals('test-op', $span->getOperationName());
        $this->assertEquals('test-service', $span->serviceName);
        $this->assertEquals(Span::KIND_SERVER, $span->kind);
        $this->assertEquals(['key' => 'value'], $span->getAttributes());
        $this->assertFalse($span->isEnded());
    }

    public function testConstructorGeneratesTraceIdWhenNull(): void
    {
        $span = new Span(
            operationName: 'test',
            serviceName: 'test',
        );

        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $span->traceId);
        $this->assertNull($span->parentSpanId);
    }

    public function testConstructorDefaultsToInternalKind(): void
    {
        $span = new Span(operationName: 'test', serviceName: 'test');
        $this->assertEquals(Span::KIND_INTERNAL, $span->kind);
    }

    public function testSetAttribute(): void
    {
        $span = new Span(operationName: 'test', serviceName: 'test');
        $result = $span->setAttribute('http.method', 'GET');

        $this->assertSame($span, $result); // Returns $this for chaining
        $this->assertEquals('GET', $span->getAttributes()['http.method']);
    }

    public function testSetAttributeAfterEndIsNoOp(): void
    {
        $span = new Span(operationName: 'test', serviceName: 'test');
        $span->end();
        $span->setAttribute('key', 'value');

        $this->assertArrayNotHasKey('key', $span->getAttributes());
    }

    public function testSetAttributes(): void
    {
        $span = new Span(operationName: 'test', serviceName: 'test');
        $span->setAttributes(['a' => 1, 'b' => 2]);

        $attrs = $span->getAttributes();
        $this->assertEquals(1, $attrs['a']);
        $this->assertEquals(2, $attrs['b']);
    }

    public function testSetStatus(): void
    {
        $span = new Span(operationName: 'test', serviceName: 'test');
        $span->setStatus(Span::STATUS_ERROR, 'Something failed');

        $this->assertEquals(Span::STATUS_ERROR, $span->getStatus());
    }

    public function testSetStatusAfterEndIsNoOp(): void
    {
        $span = new Span(operationName: 'test', serviceName: 'test');
        $span->end();
        $span->setStatus(Span::STATUS_ERROR, 'Should not set');

        $this->assertEquals(Span::STATUS_UNSET, $span->getStatus());
    }

    public function testAddEvent(): void
    {
        $span = new Span(operationName: 'test', serviceName: 'test');
        $span->addEvent('cache.miss', ['key' => 'user:123']);

        $data = $span->toArray();
        $this->assertCount(1, $data['events']);
        $this->assertEquals('cache.miss', $data['events'][0]['name']);
        $this->assertArrayHasKey('timestamp', $data['events'][0]);
        $this->assertEquals(['key' => 'user:123'], $data['events'][0]['attributes']);
    }

    public function testAddEventWithoutAttributes(): void
    {
        $span = new Span(operationName: 'test', serviceName: 'test');
        $span->addEvent('simple.event');

        $data = $span->toArray();
        $this->assertCount(1, $data['events']);
        $this->assertEquals('simple.event', $data['events'][0]['name']);
        $this->assertArrayNotHasKey('attributes', $data['events'][0]);
    }

    public function testAddEventAfterEndIsNoOp(): void
    {
        $span = new Span(operationName: 'test', serviceName: 'test');
        $span->end();
        $span->addEvent('should.not.add');

        $data = $span->toArray();
        $this->assertCount(0, $data['events']);
    }

    public function testUpdateOperationName(): void
    {
        $span = new Span(operationName: 'GET /api/users/42', serviceName: 'test');
        $span->updateOperationName('GET /api/users/:id');

        $this->assertEquals('GET /api/users/:id', $span->getOperationName());
    }

    public function testUpdateOperationNameAfterEndIsNoOp(): void
    {
        $span = new Span(operationName: 'original', serviceName: 'test');
        $span->end();
        $span->updateOperationName('updated');

        $this->assertEquals('original', $span->getOperationName());
    }

    public function testEnd(): void
    {
        $span = new Span(operationName: 'test', serviceName: 'test');
        $this->assertFalse($span->isEnded());

        $span->end();
        $this->assertTrue($span->isEnded());

        $data = $span->toArray();
        $this->assertNotNull($data['endTime']);
        $this->assertNotNull($data['duration']);
        $this->assertIsInt($data['duration']);
        $this->assertGreaterThanOrEqual(0, $data['duration']);
    }

    public function testEndIsIdempotent(): void
    {
        $span = new Span(operationName: 'test', serviceName: 'test');
        $span->end();
        $firstData = $span->toArray();

        $span->end(); // Second call
        $secondData = $span->toArray();

        $this->assertEquals($firstData['endTime'], $secondData['endTime']);
        $this->assertEquals($firstData['duration'], $secondData['duration']);
    }

    public function testToArray(): void
    {
        $span = new Span(
            operationName: 'POST /api/orders',
            serviceName: 'api-server',
            kind: Span::KIND_SERVER,
            traceId: 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6',
            parentSpanId: 'a1b2c3d4e5f6a7b8',
            attributes: ['http.method' => 'POST'],
        );
        $span->setStatus(Span::STATUS_OK);
        $span->end();

        $data = $span->toArray();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $data['id']);
        $this->assertEquals('a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6', $data['traceId']);
        $this->assertEquals('a1b2c3d4e5f6a7b8', $data['parentSpanId']);
        $this->assertEquals('POST /api/orders', $data['operationName']);
        $this->assertEquals('api-server', $data['serviceName']);
        $this->assertEquals('server', $data['kind']);
        $this->assertNotNull($data['startTime']);
        $this->assertNotNull($data['endTime']);
        $this->assertIsInt($data['duration']);
        $this->assertEquals('ok', $data['status']);
        $this->assertNull($data['statusMessage']);
        $this->assertIsObject($data['attributes']);
        $this->assertEquals('POST', $data['attributes']->{'http.method'});
        $this->assertIsArray($data['events']);
    }

    public function testToArrayBeforeEnd(): void
    {
        $span = new Span(operationName: 'test', serviceName: 'test');
        $data = $span->toArray();

        $this->assertNull($data['endTime']);
        $this->assertNull($data['duration']);
    }

    public function testToArrayStatusMessageIncluded(): void
    {
        $span = new Span(operationName: 'test', serviceName: 'test');
        $span->setStatus(Span::STATUS_ERROR, 'Connection refused');
        $span->end();

        $data = $span->toArray();
        $this->assertEquals('error', $data['status']);
        $this->assertEquals('Connection refused', $data['statusMessage']);
    }

    public function testSpanKindConstants(): void
    {
        $this->assertEquals('client', Span::KIND_CLIENT);
        $this->assertEquals('server', Span::KIND_SERVER);
        $this->assertEquals('producer', Span::KIND_PRODUCER);
        $this->assertEquals('consumer', Span::KIND_CONSUMER);
        $this->assertEquals('internal', Span::KIND_INTERNAL);
    }

    public function testSpanStatusConstants(): void
    {
        $this->assertEquals('ok', Span::STATUS_OK);
        $this->assertEquals('error', Span::STATUS_ERROR);
        $this->assertEquals('unset', Span::STATUS_UNSET);
    }
}
