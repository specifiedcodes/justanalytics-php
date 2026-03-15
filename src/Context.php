<?php

declare(strict_types=1);

namespace JustAnalytics;

/**
 * Request-scoped context for trace propagation and user/tag state.
 *
 * PHP's request lifecycle naturally provides isolation -- each request gets
 * its own process/thread state. This class uses a global singleton pattern
 * that is safe because PHP resets state between requests.
 *
 * @package JustAnalytics
 */
final class Context
{
    /** Stack of active spans (most recent is last) */
    private static array $spanStack = [];

    /** Current trace ID */
    private static ?string $traceId = null;

    /** User context set via JustAnalytics::setUser() */
    private static ?array $user = null;

    /** Tags set via JustAnalytics::setTag() */
    private static array $tags = [];

    /**
     * Push a span onto the active span stack.
     *
     * @param Span $span The span to make active
     */
    public static function pushSpan(Span $span): void
    {
        self::$spanStack[] = $span;
    }

    /**
     * Pop the most recent span from the stack.
     *
     * @return Span|null The popped span, or null if stack is empty
     */
    public static function popSpan(): ?Span
    {
        return array_pop(self::$spanStack) ?: null;
    }

    /**
     * Get the currently active span (top of stack).
     *
     * @return Span|null The active span, or null if none
     */
    public static function getActiveSpan(): ?Span
    {
        $count = count(self::$spanStack);
        return $count > 0 ? self::$spanStack[$count - 1] : null;
    }

    /**
     * Set the current trace ID.
     *
     * @param string|null $traceId The trace ID
     */
    public static function setTraceId(?string $traceId): void
    {
        self::$traceId = $traceId;
    }

    /**
     * Get the current trace ID.
     *
     * @return string|null
     */
    public static function getTraceId(): ?string
    {
        // Prefer trace ID from active span, fall back to explicitly set one
        $activeSpan = self::getActiveSpan();
        if ($activeSpan !== null) {
            return $activeSpan->traceId;
        }
        return self::$traceId;
    }

    /**
     * Set user context.
     *
     * @param array{id?: string, email?: string, username?: string}|null $user
     */
    public static function setUser(?array $user): void
    {
        self::$user = $user;
    }

    /**
     * Get user context.
     *
     * @return array{id?: string, email?: string, username?: string}|null
     */
    public static function getUser(): ?array
    {
        return self::$user;
    }

    /**
     * Set a tag.
     *
     * @param string $key Tag key
     * @param string $value Tag value
     */
    public static function setTag(string $key, string $value): void
    {
        self::$tags[$key] = $value;
    }

    /**
     * Get all tags.
     *
     * @return array<string, string>
     */
    public static function getTags(): array
    {
        return self::$tags;
    }

    /**
     * Reset all context state.
     *
     * Called during SDK initialization and shutdown to ensure clean state.
     */
    public static function reset(): void
    {
        self::$spanStack = [];
        self::$traceId = null;
        self::$user = null;
        self::$tags = [];
    }
}
