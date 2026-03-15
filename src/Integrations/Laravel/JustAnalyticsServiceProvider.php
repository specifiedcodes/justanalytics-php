<?php

declare(strict_types=1);

namespace JustAnalytics\Integrations\Laravel;

use Illuminate\Support\ServiceProvider;
use JustAnalytics\Client;
use JustAnalytics\JustAnalytics;

/**
 * Laravel service provider for JustAnalytics SDK.
 *
 * Automatically initializes the SDK from config/justanalytics.php,
 * registers the middleware, and publishes the config file.
 *
 * @package JustAnalytics\Integrations\Laravel
 */
class JustAnalyticsServiceProvider extends ServiceProvider
{
    /**
     * Register the SDK client as a singleton in the container.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/config/justanalytics.php',
            'justanalytics',
        );

        $this->app->singleton(Client::class, function () {
            return JustAnalytics::getClient();
        });
    }

    /**
     * Boot the SDK: initialize from config and register middleware.
     */
    public function boot(): void
    {
        // Publish config file
        $this->publishes([
            __DIR__ . '/config/justanalytics.php' => $this->app->configPath('justanalytics.php'),
        ], 'justanalytics-config');

        /** @var array<string, mixed> $config */
        $config = $this->app->make('config')->get('justanalytics', []);

        // Only initialize if credentials are configured
        if (!empty($config['site_id']) && !empty($config['api_key'])) {
            $this->initializeSdk($config);
            $this->registerMiddleware();
        }
    }

    /**
     * Initialize the SDK from Laravel config.
     *
     * @param array<string, mixed> $config
     */
    private function initializeSdk(array $config): void
    {
        if (JustAnalytics::isInitialized()) {
            return;
        }

        $options = [
            'siteId' => $config['site_id'] ?? '',
            'apiKey' => $config['api_key'] ?? '',
            'serviceName' => $config['service_name'] ?? 'laravel',
            'environment' => $config['environment'] ?? null,
            'release' => $config['release'] ?? null,
            'enabled' => $config['enabled'] ?? true,
            'debug' => $config['debug'] ?? false,
            'async' => $config['async'] ?? true,
            'maxBatchSize' => $config['max_batch_size'] ?? 100,
            'timeout' => $config['timeout'] ?? 5,
        ];

        if (!empty($config['server_url'])) {
            $options['serverUrl'] = $config['server_url'];
        }

        try {
            JustAnalytics::init($options);
        } catch (\Throwable $e) {
            // Log but don't crash the app
            if ($config['debug'] ?? false) {
                error_log('[JustAnalytics] Failed to initialize: ' . $e->getMessage());
            }
        }
    }

    /**
     * Register the JustAnalytics middleware in the HTTP kernel.
     */
    private function registerMiddleware(): void
    {
        /** @var \Illuminate\Contracts\Http\Kernel $kernel */
        $kernel = $this->app->make(\Illuminate\Contracts\Http\Kernel::class);

        if (method_exists($kernel, 'pushMiddleware')) {
            $kernel->pushMiddleware(JustAnalyticsMiddleware::class);
        }
    }
}
