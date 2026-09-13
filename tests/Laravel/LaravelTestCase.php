<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Laravel;

use Orchestra\Testbench\TestCase;
use Psr\Http\Client\ClientInterface;
use Thayron\CjDropshipping\CjClient;
use Thayron\CjDropshipping\Laravel\CjDropshippingServiceProvider;
use Thayron\CjDropshipping\Laravel\Facades\CjDropshipping;
use Thayron\CjDropshipping\Tests\Support\MockHttpClient;

abstract class LaravelTestCase extends TestCase
{
    protected const API_KEY = 'test-api-key';

    protected function getPackageProviders($app): array
    {
        return [CjDropshippingServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['CjDropshipping' => CjDropshipping::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');
        $app['config']->set('cjdropshipping.api_key', self::API_KEY);
    }

    /**
     * Route the SDK HTTP calls to a mock client.
     */
    protected function fakeCjHttp(): MockHttpClient
    {
        $http = new MockHttpClient();

        $this->app->instance(ClientInterface::class, $http);
        $this->app->forgetInstance(CjClient::class);

        return $http;
    }
}
