<?php

declare(strict_types=1);

namespace JustAnalytics;

/**
 * Configuration object for the JustAnalytics PHP SDK.
 *
 * Validates and stores all SDK configuration options. Created during
 * JustAnalytics::init() and immutable after construction.
 *
 * @package JustAnalytics
 */
final class Configuration
{
    /** Default JustAnalytics server URL */
    private const DEFAULT_SERVER_URL = 'https://justanalytics.up.railway.app';

    /** SDK version */
    public const SDK_VERSION = '0.1.0';

    /** Site ID from JustAnalytics dashboard */
    public readonly string $siteId;

    /** API key (format: ja_sk_...) */
    public readonly string $apiKey;

    /** Service name (e.g., "api-server", "worker") */
    public readonly string $serviceName;

    /** Deployment environment (e.g., "production", "staging") */
    public readonly ?string $environment;

    /** Release/version string */
    public readonly ?string $release;

    /** Base URL of JustAnalytics server */
    public readonly string $serverUrl;

    /** Enable debug logging */
    public readonly bool $debug;

    /** Maximum items per batch before flush */
    public readonly int $maxBatchSize;

    /** Enable/disable the SDK */
    public readonly bool $enabled;

    /** Use async transport via register_shutdown_function */
    public readonly bool $async;

    /** HTTP request timeout in seconds */
    public readonly int $timeout;

    /**
     * Create a new Configuration from an options array.
     *
     * @param array<string, mixed> $options Configuration options
     * @throws \InvalidArgumentException If required fields are missing
     */
    public function __construct(array $options)
    {
        if (empty($options['siteId'])) {
            throw new \InvalidArgumentException(
                '[JustAnalytics] init() requires "siteId". Get it from your JustAnalytics dashboard.'
            );
        }

        if (empty($options['apiKey'])) {
            throw new \InvalidArgumentException(
                '[JustAnalytics] init() requires "apiKey". Create one in your JustAnalytics site settings.'
            );
        }

        if (empty($options['serviceName'])) {
            throw new \InvalidArgumentException(
                '[JustAnalytics] init() requires "serviceName" (e.g. "api-server", "worker").'
            );
        }

        $this->siteId = (string) $options['siteId'];
        $this->apiKey = (string) $options['apiKey'];
        $this->serviceName = (string) $options['serviceName'];
        $this->environment = isset($options['environment']) ? (string) $options['environment'] : null;
        $this->release = isset($options['release']) ? (string) $options['release'] : null;
        $this->serverUrl = (string) ($options['serverUrl']
            ?? ($_ENV['JUSTANALYTICS_URL'] ?? ($_SERVER['JUSTANALYTICS_URL'] ?? self::DEFAULT_SERVER_URL)));
        $this->debug = (bool) ($options['debug'] ?? false);
        $this->maxBatchSize = (int) ($options['maxBatchSize'] ?? 100);
        $this->enabled = (bool) ($options['enabled'] ?? true);
        $this->async = (bool) ($options['async'] ?? false);
        $this->timeout = (int) ($options['timeout'] ?? 5);
    }

    /**
     * Get the User-Agent header value.
     *
     * @return string User-Agent string
     */
    public function getUserAgent(): string
    {
        return 'justanalytics-php/' . self::SDK_VERSION;
    }
}
