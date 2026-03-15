<?php

declare(strict_types=1);

namespace JustAnalytics;

/**
 * W3C Trace Context (traceparent) parsing and serialization.
 *
 * Format: "00-{traceId}-{spanId}-{flags}"
 * - version: "00" (only supported version)
 * - traceId: 32-char lowercase hex (128-bit, must not be all zeros)
 * - spanId: 16-char lowercase hex (64-bit, must not be all zeros)
 * - flags: 2-char hex ("01" = sampled, "00" = not sampled)
 *
 * @package JustAnalytics
 */
final class TraceContext
{
    /** All-zero trace ID (invalid per W3C spec) */
    private const ZERO_TRACE_ID = '00000000000000000000000000000000';

    /** All-zero span ID (invalid per W3C spec) */
    private const ZERO_SPAN_ID = '0000000000000000';

    /**
     * Generate a 32-character lowercase hex trace ID.
     *
     * Uses random_bytes(16) for 128 bits of cryptographic randomness.
     *
     * @return string 32-character lowercase hex string
     */
    public static function generateTraceId(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * Generate a 16-character lowercase hex span ID.
     *
     * Uses random_bytes(8) for 64 bits of cryptographic randomness.
     *
     * @return string 16-character lowercase hex string
     */
    public static function generateSpanId(): string
    {
        return bin2hex(random_bytes(8));
    }

    /**
     * Generate a 24-character hex event ID.
     *
     * Uses random_bytes(12) for 96 bits of cryptographic randomness.
     *
     * @return string 24-character lowercase hex string
     */
    public static function generateEventId(): string
    {
        return bin2hex(random_bytes(12));
    }

    /**
     * Parse a W3C traceparent header string.
     *
     * Returns null for invalid or malformed headers (does not throw).
     *
     * @param string $header The traceparent header string
     * @return array{version: string, traceId: string, parentSpanId: string, traceFlags: string}|null
     */
    public static function parseTraceparent(string $header): ?array
    {
        if ($header === '') {
            return null;
        }

        $parts = explode('-', $header);
        if (count($parts) !== 4) {
            return null;
        }

        [$version, $traceId, $parentSpanId, $traceFlags] = $parts;

        // Validate version (only "00" supported)
        if ($version !== '00') {
            return null;
        }

        // Validate traceId: 32 hex chars, not all zeros
        if (!preg_match('/^[0-9a-f]{32}$/', $traceId) || $traceId === self::ZERO_TRACE_ID) {
            return null;
        }

        // Validate parentSpanId: 16 hex chars, not all zeros
        if (!preg_match('/^[0-9a-f]{16}$/', $parentSpanId) || $parentSpanId === self::ZERO_SPAN_ID) {
            return null;
        }

        // Validate traceFlags: 2 hex chars
        if (!preg_match('/^[0-9a-f]{2}$/', $traceFlags)) {
            return null;
        }

        return [
            'version' => $version,
            'traceId' => $traceId,
            'parentSpanId' => $parentSpanId,
            'traceFlags' => $traceFlags,
        ];
    }

    /**
     * Serialize a W3C traceparent header string.
     *
     * Produces: "00-{traceId}-{spanId}-{flags}"
     *
     * @param string $traceId 32-character hex trace ID
     * @param string $spanId 16-character hex span ID
     * @param bool $sampled Whether the trace is sampled (default: true)
     * @return string W3C traceparent header string
     */
    public static function serializeTraceparent(string $traceId, string $spanId, bool $sampled = true): string
    {
        $flags = $sampled ? '01' : '00';
        return "00-{$traceId}-{$spanId}-{$flags}";
    }
}
