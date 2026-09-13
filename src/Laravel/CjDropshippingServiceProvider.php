<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Laravel;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Psr\Http\Client\ClientInterface;
use Thayron\CjDropshipping\Auth\Psr16TokenStore;
use Thayron\CjDropshipping\CjClient;
use Thayron\CjDropshipping\Config;

final class CjDropshippingServiceProvider extends ServiceProvider
{
    private const CONFIG_PATH = __DIR__.'/../../config/cjdropshipping.php';

    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG_PATH, 'cjdropshipping');

        $this->app->singleton(CjClient::class, function (Application $app): CjClient {
            /** @var array<string, mixed> $settings */
            $settings = $app->make('config')->get('cjdropshipping', []);
            $cacheStore = $settings['cache_store'] ?? null;

            return CjClient::create(
                new Config(
                    apiKey: is_string($settings['api_key'] ?? null) ? $settings['api_key'] : '',
                    baseUri: is_string($settings['base_uri'] ?? null) ? $settings['base_uri'] : Config::DEFAULT_BASE_URI,
                    timeout: is_numeric($settings['timeout'] ?? null) ? (float) $settings['timeout'] : 30.0,
                    maxRetries: is_numeric($settings['max_retries'] ?? null) ? (int) $settings['max_retries'] : 2,
                    retryBaseDelayMs: is_numeric($settings['retry_base_delay_ms'] ?? null) ? (int) $settings['retry_base_delay_ms'] : 1000,
                ),
                tokenStore: new Psr16TokenStore($app->make(CacheFactory::class)->store(is_string($cacheStore) ? $cacheStore : null)),
                httpClient: $app->bound(ClientInterface::class) ? $app->make(ClientInterface::class) : null,
            );
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([self::CONFIG_PATH => $this->app->configPath('cjdropshipping.php')], 'cjdropshipping-config');
        }
    }
}
