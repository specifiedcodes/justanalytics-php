<?php

declare(strict_types=1);

namespace JustAnalytics\Integrations\Symfony\DependencyInjection;

use JustAnalytics\Client;
use JustAnalytics\Integrations\Symfony\EventListener\ExceptionListener;
use JustAnalytics\Integrations\Symfony\EventListener\RequestListener;
use JustAnalytics\JustAnalytics;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\Extension;

/**
 * Symfony DI container configuration for JustAnalytics.
 *
 * Registers the SDK client, request listener, and exception listener
 * as services in the Symfony container.
 *
 * @package JustAnalytics\Integrations\Symfony\DependencyInjection
 */
class JustAnalyticsExtension extends Extension
{
    /**
     * Load and configure the JustAnalytics services.
     *
     * @param array<int, array<string, mixed>> $configs Bundle configuration
     * @param ContainerBuilder $container The container builder
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->processConfigs($configs);

        // Initialize SDK if credentials are provided
        if (!empty($config['site_id']) && !empty($config['api_key'])) {
            $this->initializeSdk($config);
        }

        // Register Client as a service
        $clientDefinition = new Definition(Client::class);
        $clientDefinition->setFactory([JustAnalytics::class, 'getClient']);
        $clientDefinition->setPublic(true);
        $container->setDefinition(Client::class, $clientDefinition);
        $container->setAlias('justanalytics.client', Client::class);

        // Register RequestListener
        $requestListenerDef = new Definition(RequestListener::class);
        $requestListenerDef->addTag('kernel.event_listener', [
            'event' => 'kernel.request',
            'method' => 'onKernelRequest',
            'priority' => 256,
        ]);
        $requestListenerDef->addTag('kernel.event_listener', [
            'event' => 'kernel.response',
            'method' => 'onKernelResponse',
            'priority' => -256,
        ]);
        $requestListenerDef->addTag('kernel.event_listener', [
            'event' => 'kernel.terminate',
            'method' => 'onKernelTerminate',
            'priority' => -256,
        ]);
        $container->setDefinition(RequestListener::class, $requestListenerDef);

        // Register ExceptionListener
        $exceptionListenerDef = new Definition(ExceptionListener::class);
        $exceptionListenerDef->addTag('kernel.event_listener', [
            'event' => 'kernel.exception',
            'method' => 'onKernelException',
            'priority' => 128,
        ]);
        $container->setDefinition(ExceptionListener::class, $exceptionListenerDef);
    }

    /**
     * Get the alias for this extension.
     *
     * @return string
     */
    public function getAlias(): string
    {
        return 'just_analytics';
    }

    /**
     * Process and merge configuration arrays.
     *
     * @param array<int, array<string, mixed>> $configs
     * @return array<string, mixed>
     */
    private function processConfigs(array $configs): array
    {
        $merged = [];
        foreach ($configs as $config) {
            $merged = array_merge($merged, $config);
        }
        return $merged;
    }

    /**
     * Initialize the SDK from Symfony config.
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
            'serviceName' => $config['service_name'] ?? 'symfony',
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
            if ($config['debug'] ?? false) {
                error_log('[JustAnalytics] Failed to initialize: ' . $e->getMessage());
            }
        }
    }
}
