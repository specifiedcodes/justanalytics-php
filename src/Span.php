<?php

declare(strict_types=1);

namespace JustAnalytics;

/**
 * Span represents a single timed operation within a distributed trace.
 *
 * Spans are created by JustAnalytics::startSpan() and track the duration
 * of operations with attributes, events, and status information.
 *
 * The toArray() method serializes the span to the exact format expected
 * by POST /api/ingest/spans.
 *
 * @package JustAnalytics
 */
final class Span
{
    /** Valid span kinds (OpenTelemetry-compatible) */
    public const KIND_CLIENT = 'client';
    public const KIND_SERVER = 'server';
    public const KIND_PRODUCER = 'producer';
    public const KIND_CONSUMER = 'consumer';
    public const KIND_INTERNAL = 'internal';

    /** Valid span statuses */
    public const STATUS_OK = 'ok';
    public const STATUS_ERROR = 'error';
    public const STATUS_UNSET = 'unset';

    /** 16-character hex span ID */
    public readonly string $id;

    /** 32-character hex trace ID */
    public readonly string $traceId;

    /** Parent span ID, or null for root spans */
    public readonly ?string $parentSpanId;

    /** Operation name */
    private string $operationName;

    /** Service name */
    public readonly string $serviceName;

    /** Span kind */
    public readonly string $kind;

    /** Wall-clock start time */
    public readonly float $startTime;

    /** Wall-clock start time as DateTimeImmutable */
    public readonly \DateTimeImmutable $startDateTime;

    /** End time as float (microtime) */
    private ?float $endTime = null;

    /** Duration in milliseconds */
    private ?int $duration = null;

    /** Span status */
    private string $status = self::STATUS_UNSET;

    /** Status message */
    private ?string $statusMessage = null;

    /** Span attributes */
    private array $attributes = [];

    /** Span events */
    private array $events = [];

    /** Whether this span has been ended */
    private bool $ended = false;

    /**
     * Create a new Span.
     *
     * @param string $operationName Operation name (e.g., "POST /api/users")
     * @param string $serviceName Service name (e.g., "api-server")
     * @param string $kind Span kind (client, server, internal, etc.)
     * @param string $traceId 32-char hex trace ID
     * @param string|null $parentSpanId Parent span ID or null for root spans
     * @param array<string, mixed> $attributes Initial attributes
     */
    public function __construct(
        string $operationName,
        string $serviceName,
        string $kind = self::KIND_INTERNAL,
        ?string $traceId = null,
        ?string $parentSpanId = null,
        array $attributes = [],
    ) {
        $this->id = TraceContext::generateSpanId();
        $this->traceId = $traceId ?? TraceContext::generateTraceId();
        $this->parentSpanId = $parentSpanId;
        $this->operationName = $operationName;
        $this->serviceName = $serviceName;
        $this->kind = $kind;
        $this->startTime = microtime(true);
        $this->startDateTime = new \DateTimeImmutable();
        $this->attributes = $attributes;
    }

    /**
     * Get the operation name.
     *
     * @return string
     */
    public function getOperationName(): string
    {
        return $this->operationName;
    }

    /**
     * Set a single attribute on the span.
     *
     * @param string $key Attribute key
     * @param mixed $value Attribute value
     * @return $this
     */
    public function setAttribute(string $key, mixed $value): static
    {
        if ($this->ended) {
            return $this;
        }
        $this->attributes[$key] = $value;
        return $this;
    }

    /**
     * Set multiple attributes on the span.
     *
     * @param array<string, mixed> $attributes Key-value pairs
     * @return $this
     */
    public function setAttributes(array $attributes): static
    {
        if ($this->ended) {
            return $this;
        }
        $this->attributes = array_merge($this->attributes, $attributes);
        return $this;
    }

    /**
     * Set the span's status.
     *
     * @param string $status One of 'ok', 'error', 'unset'
     * @param string|null $message Optional status message
     * @return $this
     */
    public function setStatus(string $status, ?string $message = null): static
    {
        if ($this->ended) {
            return $this;
        }
        $this->status = $status;
        $this->statusMessage = $message;
        return $this;
    }

    /**
     * Add a timestamped event to the span.
     *
     * @param string $name Event name
     * @param array<string, mixed>|null $attributes Optional event attributes
     * @return $this
     */
    public function addEvent(string $name, ?array $attributes = null): static
    {
        if ($this->ended) {
            return $this;
        }

        $event = [
            'name' => $name,
            'timestamp' => (new \DateTimeImmutable())->format('Y-m-d\TH:i:s.u\Z'),
        ];

        if ($attributes !== null) {
            $event['attributes'] = $attributes;
        }

        $this->events[] = $event;
        return $this;
    }

    /**
     * Update the operation name after span creation.
     *
     * @param string $name The new operation name
     * @return $this
     */
    public function updateOperationName(string $name): static
    {
        if ($this->ended) {
            return $this;
        }
        $this->operationName = $name;
        return $this;
    }

    /**
     * Mark the span as ended and calculate duration.
     *
     * Calling end() multiple times is a no-op (idempotent).
     */
    public function end(): void
    {
        if ($this->ended) {
            return;
        }
        $this->ended = true;
        $this->endTime = microtime(true);
        // Duration in integer milliseconds
        $this->duration = (int) round(($this->endTime - $this->startTime) * 1000);
    }

    /**
     * Whether this span has been ended.
     *
     * @return bool
     */
    public function isEnded(): bool
    {
        return $this->ended;
    }

    /**
     * Get the current status.
     *
     * @return string
     */
    public function getStatus(): string
    {
        return $this->status;
    }

    /**
     * Get all attributes.
     *
     * @return array<string, mixed>
     */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    /**
     * Serialize the span to the payload format expected by POST /api/ingest/spans.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $endDateTime = $this->endTime !== null
            ? \DateTimeImmutable::createFromFormat('U.u', sprintf('%.6f', $this->endTime))
            : null;

        return [
            'id' => $this->id,
            'traceId' => $this->traceId,
            'parentSpanId' => $this->parentSpanId,
            'operationName' => $this->operationName,
            'serviceName' => $this->serviceName,
            'kind' => $this->kind,
            'startTime' => $this->startDateTime->format('Y-m-d\TH:i:s.u\Z'),
            'endTime' => $endDateTime ? $endDateTime->format('Y-m-d\TH:i:s.u\Z') : null,
            'duration' => $this->duration,
            'status' => $this->status,
            'statusMessage' => $this->statusMessage,
            'attributes' => $this->attributes ?: new \stdClass(),
            'events' => $this->events,
        ];
    }
}
