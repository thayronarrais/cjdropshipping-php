<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests;

use GuzzleHttp\Psr7\HttpFactory;
use PHPUnit\Framework\TestCase as BaseTestCase;
use Psr\Http\Message\RequestInterface;
use Thayron\CjDropshipping\Config;
use Thayron\CjDropshipping\Http\Transport;
use Thayron\CjDropshipping\Tests\Support\FakeSleeper;
use Thayron\CjDropshipping\Tests\Support\MockHttpClient;

abstract class TestCase extends BaseTestCase
{
    protected const API_KEY = 'test-api-key';

    protected MockHttpClient $http;

    protected FakeSleeper $sleeper;

    protected function setUp(): void
    {
        parent::setUp();

        $this->http = new MockHttpClient();
        $this->sleeper = new FakeSleeper();
    }

    protected function config(int $maxRetries = 2, int $retryBaseDelayMs = 1000): Config
    {
        return new Config(self::API_KEY, maxRetries: $maxRetries, retryBaseDelayMs: $retryBaseDelayMs);
    }

    protected function transport(?Config $config = null): Transport
    {
        $factory = new HttpFactory();

        return new Transport($config ?? $this->config(), $this->http, $factory, $factory, $this->sleeper);
    }

    /**
     * @return array<array-key, mixed>
     */
    protected static function fixture(string $name): array
    {
        $envelope = json_decode((string) file_get_contents(__DIR__."/Fixtures/{$name}.json"), true, flags: JSON_THROW_ON_ERROR);

        return is_array($envelope) ? $envelope : [];
    }

    /**
     * @return array<array-key, mixed>
     */
    protected static function fixtureData(string $name): array
    {
        $data = self::fixture($name)['data'] ?? null;

        return is_array($data) ? $data : [];
    }

    /**
     * @return array<array-key, mixed>
     */
    protected static function queryOf(RequestInterface $request): array
    {
        parse_str($request->getUri()->getQuery(), $query);

        return $query;
    }

    /**
     * @return array<array-key, mixed>
     */
    protected static function jsonBodyOf(RequestInterface $request): array
    {
        $body = json_decode((string) $request->getBody(), true);

        return is_array($body) ? $body : [];
    }
}
