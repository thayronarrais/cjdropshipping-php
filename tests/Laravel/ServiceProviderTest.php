<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Laravel;

use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Thayron\CjDropshipping\Auth\TokenManager;
use Thayron\CjDropshipping\CjClient;
use Thayron\CjDropshipping\Config;
use Thayron\CjDropshipping\Laravel\Facades\CjDropshipping;

final class ServiceProviderTest extends LaravelTestCase
{
    public function test_registers_client_as_singleton(): void
    {
        $this->assertInstanceOf(CjClient::class, $this->app->make(CjClient::class));
        $this->assertSame($this->app->make(CjClient::class), $this->app->make(CjClient::class));
    }

    public function test_merges_default_config(): void
    {
        $this->assertSame(Config::DEFAULT_BASE_URI, config('cjdropshipping.base_uri'));
        $this->assertSame(2, config('cjdropshipping.max_retries'));
        $this->assertSame(1000, config('cjdropshipping.retry_base_delay_ms'));
    }

    public function test_facade_resolves_client(): void
    {
        $this->assertSame($this->app->make(CjClient::class), CjDropshipping::getFacadeRoot());
    }

    public function test_stores_token_in_laravel_cache(): void
    {
        $this->fakeCjHttp()->queueFixture('token');

        $this->assertSame('123456789', CjDropshipping::openId());

        $stored = Cache::get(TokenManager::storeKeyFor(self::API_KEY));
        $this->assertIsArray($stored);
        $this->assertSame('fixture-access-token', $stored['accessToken']);
    }

    public function test_missing_api_key_fails_when_client_is_resolved(): void
    {
        config()->set('cjdropshipping.api_key', null);
        $this->app->forgetInstance(CjClient::class);

        $this->expectException(InvalidArgumentException::class);

        $this->app->make(CjClient::class);
    }
}
