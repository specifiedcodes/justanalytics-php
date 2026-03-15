<?php

declare(strict_types=1);

namespace JustAnalytics\Tests\Integrations\Laravel;

use JustAnalytics\Context;
use JustAnalytics\Integrations\Laravel\JustAnalyticsServiceProvider;
use JustAnalytics\JustAnalytics;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the Laravel ServiceProvider.
 *
 * Note: These tests verify the provider class structure and behavior
 * without a full Laravel application. Integration tests with a real
 * Laravel app would use Orchestra Testbench.
 */
class ServiceProviderTest extends TestCase
{
    protected function setUp(): void
    {
        JustAnalytics::close();
        JustAnalytics::setClient(null);
        Context::reset();
    }

    protected function tearDown(): void
    {
        JustAnalytics::close();
        JustAnalytics::setClient(null);
        Context::reset();
    }

    public function testProviderClassExists(): void
    {
        $this->assertTrue(class_exists(JustAnalyticsServiceProvider::class));
    }

    public function testProviderExtendsServiceProvider(): void
    {
        $reflection = new \ReflectionClass(JustAnalyticsServiceProvider::class);
        $this->assertTrue($reflection->isSubclassOf(\Illuminate\Support\ServiceProvider::class));
    }

    public function testProviderHasRegisterMethod(): void
    {
        $reflection = new \ReflectionClass(JustAnalyticsServiceProvider::class);
        $this->assertTrue($reflection->hasMethod('register'));
    }

    public function testProviderHasBootMethod(): void
    {
        $reflection = new \ReflectionClass(JustAnalyticsServiceProvider::class);
        $this->assertTrue($reflection->hasMethod('boot'));
    }

    public function testConfigFileExists(): void
    {
        $configPath = __DIR__ . '/../../../src/Integrations/Laravel/config/justanalytics.php';
        $this->assertFileExists($configPath);
    }

    public function testConfigFileReturnsArray(): void
    {
        $config = require __DIR__ . '/../../../src/Integrations/Laravel/config/justanalytics.php';
        $this->assertIsArray($config);
    }

    public function testConfigFileHasRequiredKeys(): void
    {
        $config = require __DIR__ . '/../../../src/Integrations/Laravel/config/justanalytics.php';

        $requiredKeys = [
            'site_id',
            'api_key',
            'service_name',
            'environment',
            'release',
            'server_url',
            'enabled',
            'debug',
            'async',
            'max_batch_size',
            'timeout',
        ];

        foreach ($requiredKeys as $key) {
            $this->assertArrayHasKey($key, $config, "Config missing key: {$key}");
        }
    }

    public function testConfigDefaults(): void
    {
        $config = require __DIR__ . '/../../../src/Integrations/Laravel/config/justanalytics.php';

        $this->assertTrue($config['enabled']);
        $this->assertFalse($config['debug']);
        $this->assertTrue($config['async']);
        $this->assertEquals(100, $config['max_batch_size']);
        $this->assertEquals(5, $config['timeout']);
    }
}
