<?php

declare(strict_types=1);

namespace JustAnalytics\Integrations\Symfony;

use JustAnalytics\Integrations\Symfony\DependencyInjection\JustAnalyticsExtension;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Symfony bundle for JustAnalytics SDK.
 *
 * Registers event listeners for kernel events to automatically create server
 * spans, capture exceptions, and flush telemetry data.
 *
 * Configuration via services.yaml or environment variables:
 * ```yaml
 * just_analytics:
 *   site_id: '%env(JUSTANALYTICS_SITE_ID)%'
 *   api_key: '%env(JUSTANALYTICS_API_KEY)%'
 *   service_name: '%env(JUSTANALYTICS_SERVICE_NAME)%'
 * ```
 *
 * @package JustAnalytics\Integrations\Symfony
 */
class JustAnalyticsBundle extends Bundle
{
    /**
     * Build the bundle: register compiler passes or extensions.
     *
     * @param ContainerBuilder $container
     */
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
    }

    /**
     * Get the container extension for this bundle.
     *
     * @return JustAnalyticsExtension
     */
    public function getContainerExtension(): JustAnalyticsExtension
    {
        return new JustAnalyticsExtension();
    }
}
