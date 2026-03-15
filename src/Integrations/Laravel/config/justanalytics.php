<?php

/**
 * JustAnalytics configuration for Laravel.
 *
 * Publish with: php artisan vendor:publish --tag=justanalytics-config
 */
return [
    /*
    |--------------------------------------------------------------------------
    | Site ID
    |--------------------------------------------------------------------------
    | Your JustAnalytics site ID from the dashboard.
    */
    'site_id' => env('JUSTANALYTICS_SITE_ID', ''),

    /*
    |--------------------------------------------------------------------------
    | API Key
    |--------------------------------------------------------------------------
    | Your JustAnalytics API key (format: ja_sk_...).
    | Create one in your JustAnalytics site settings.
    */
    'api_key' => env('JUSTANALYTICS_API_KEY', ''),

    /*
    |--------------------------------------------------------------------------
    | Service Name
    |--------------------------------------------------------------------------
    | Identifies this application in traces and error reports.
    */
    'service_name' => env('JUSTANALYTICS_SERVICE_NAME', env('APP_NAME', 'laravel')),

    /*
    |--------------------------------------------------------------------------
    | Environment
    |--------------------------------------------------------------------------
    | Deployment environment (e.g., production, staging, local).
    */
    'environment' => env('JUSTANALYTICS_ENVIRONMENT', env('APP_ENV', 'production')),

    /*
    |--------------------------------------------------------------------------
    | Release
    |--------------------------------------------------------------------------
    | Release/version string for this deployment.
    */
    'release' => env('JUSTANALYTICS_RELEASE'),

    /*
    |--------------------------------------------------------------------------
    | Server URL
    |--------------------------------------------------------------------------
    | Base URL of the JustAnalytics server.
    | Default: https://justanalytics.up.railway.app
    */
    'server_url' => env('JUSTANALYTICS_URL'),

    /*
    |--------------------------------------------------------------------------
    | Enabled
    |--------------------------------------------------------------------------
    | Enable/disable the SDK. When false, all methods are no-ops.
    */
    'enabled' => env('JUSTANALYTICS_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Debug
    |--------------------------------------------------------------------------
    | Enable debug logging to PHP's error_log.
    */
    'debug' => env('JUSTANALYTICS_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Async Transport
    |--------------------------------------------------------------------------
    | When true, data is sent via register_shutdown_function() after the
    | response is sent to the client. When false, data is sent synchronously
    | when flush() is called.
    */
    'async' => env('JUSTANALYTICS_ASYNC', true),

    /*
    |--------------------------------------------------------------------------
    | Max Batch Size
    |--------------------------------------------------------------------------
    | Maximum items per batch before an immediate flush is triggered.
    */
    'max_batch_size' => env('JUSTANALYTICS_MAX_BATCH_SIZE', 100),

    /*
    |--------------------------------------------------------------------------
    | HTTP Timeout
    |--------------------------------------------------------------------------
    | Timeout in seconds for HTTP requests to the JustAnalytics server.
    */
    'timeout' => env('JUSTANALYTICS_TIMEOUT', 5),
];
