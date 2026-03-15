<?php

declare(strict_types=1);

namespace JustAnalytics\Tests;

use JustAnalytics\TraceContext;
use PHPUnit\Framework\TestCase;

/**
 * Tests for TraceContext W3C traceparent parsing and serialization.
 */
class TraceContextTest extends TestCase
{
    public function testGenerateTraceIdReturns32HexChars(): void
    {
        $traceId = TraceContext::generateTraceId();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $traceId);
    }

    public function testGenerateTraceIdIsUnique(): void
    {
        $id1 = TraceContext::generateTraceId();
        $id2 = TraceContext::generateTraceId();
        $this->assertNotEquals($id1, $id2);
    }

    public function testGenerateSpanIdReturns16HexChars(): void
    {
        $spanId = TraceContext::generateSpanId();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $spanId);
    }

    public function testGenerateSpanIdIsUnique(): void
    {
        $id1 = TraceContext::generateSpanId();
        $id2 = TraceContext::generateSpanId();
        $this->assertNotEquals($id1, $id2);
    }

    public function testGenerateEventIdReturns24HexChars(): void
    {
        $eventId = TraceContext::generateEventId();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{24}$/', $eventId);
    }

    public function testParseValidTraceparent(): void
    {
        $header = '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01';
        $result = TraceContext::parseTraceparent($header);

        $this->assertNotNull($result);
        $this->assertEquals('00', $result['version']);
        $this->assertEquals('4bf92f3577b34da6a3ce929d0e0e4736', $result['traceId']);
        $this->assertEquals('00f067aa0ba902b7', $result['parentSpanId']);
        $this->assertEquals('01', $result['traceFlags']);
    }

    public function testParseTraceparentWithNotSampled(): void
    {
        $header = '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-00';
        $result = TraceContext::parseTraceparent($header);

        $this->assertNotNull($result);
        $this->assertEquals('00', $result['traceFlags']);
    }

    public function testParseTraceparentReturnsNullForEmptyString(): void
    {
        $this->assertNull(TraceContext::parseTraceparent(''));
    }

    public function testParseTraceparentReturnsNullForWrongPartCount(): void
    {
        $this->assertNull(TraceContext::parseTraceparent('00-abc'));
        $this->assertNull(TraceContext::parseTraceparent('00-abc-def-01-extra'));
    }

    public function testParseTraceparentReturnsNullForUnsupportedVersion(): void
    {
        $this->assertNull(TraceContext::parseTraceparent('01-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01'));
    }

    public function testParseTraceparentReturnsNullForAllZeroTraceId(): void
    {
        $this->assertNull(TraceContext::parseTraceparent('00-00000000000000000000000000000000-00f067aa0ba902b7-01'));
    }

    public function testParseTraceparentReturnsNullForAllZeroSpanId(): void
    {
        $this->assertNull(TraceContext::parseTraceparent('00-4bf92f3577b34da6a3ce929d0e0e4736-0000000000000000-01'));
    }

    public function testParseTraceparentReturnsNullForInvalidHexTraceId(): void
    {
        $this->assertNull(TraceContext::parseTraceparent('00-ZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZ-00f067aa0ba902b7-01'));
    }

    public function testParseTraceparentReturnsNullForInvalidHexSpanId(): void
    {
        $this->assertNull(TraceContext::parseTraceparent('00-4bf92f3577b34da6a3ce929d0e0e4736-ZZZZZZZZZZZZZZZZ-01'));
    }

    public function testParseTraceparentReturnsNullForInvalidFlags(): void
    {
        $this->assertNull(TraceContext::parseTraceparent('00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-ZZ'));
    }

    public function testSerializeTraceparentSampled(): void
    {
        $result = TraceContext::serializeTraceparent(
            '4bf92f3577b34da6a3ce929d0e0e4736',
            '00f067aa0ba902b7',
            true,
        );
        $this->assertEquals('00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01', $result);
    }

    public function testSerializeTraceparentNotSampled(): void
    {
        $result = TraceContext::serializeTraceparent(
            '4bf92f3577b34da6a3ce929d0e0e4736',
            '00f067aa0ba902b7',
            false,
        );
        $this->assertEquals('00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-00', $result);
    }

    public function testSerializeTraceparentDefaultSampled(): void
    {
        $result = TraceContext::serializeTraceparent(
            '4bf92f3577b34da6a3ce929d0e0e4736',
            '00f067aa0ba902b7',
        );
        $this->assertStringEndsWith('-01', $result);
    }

    public function testRoundTripParseAndSerialize(): void
    {
        $original = '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01';
        $parsed = TraceContext::parseTraceparent($original);
        $this->assertNotNull($parsed);

        $serialized = TraceContext::serializeTraceparent(
            $parsed['traceId'],
            $parsed['parentSpanId'],
            $parsed['traceFlags'] === '01',
        );
        $this->assertEquals($original, $serialized);
    }
}
