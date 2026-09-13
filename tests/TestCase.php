<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests;

use DateTimeImmutable;
use GuzzleHttp\Psr7\HttpFactory;
use PHPUnit\Framework\TestCase as BaseTestCase;
use Psr\Http\Message\RequestInterface;
use Thayron\CjDropshipping\Auth\AccessToken;
use Thayron\CjDropshipping\Auth\InMemoryTokenStore;
use Thayron\CjDropshipping\Auth\TokenManager;
use Thayron\CjDropshipping\CjClient;
use Thayron\CjDropshipping\Config;
use Thayron\CjDropshipping\Http\Connector;
use Thayron\CjDropshipping\Http\Transport;
use Thayron\CjDropshipping\Tests\Support\FakeSleeper;
use Thayron\CjDropshipping\Tests\Support\FrozenClock;
use Thayron\CjDropshipping\Tests\Support\MockHttpClient;

abstract class TestCase extends BaseTestCase
{
    protected const API_KEY = 'test-api-key';

    protected MockHttpClient $http;

    protected FakeSleeper $sleeper;

    protected FrozenClock $clock;

    protected InMemoryTokenStore $tokenStore;

    protected function setUp(): void
    {
        parent::setUp();

        $this->http = new MockHttpClient();
        $this->sleeper = new FakeSleeper();
        $this->clock = new FrozenClock(new DateTimeImmutable('2026-09-13T12:00:00+00:00'));
        $this->tokenStore = new InMemoryTokenStore();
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

    protected function tokenManager(): TokenManager
    {
        return new TokenManager($this->config(), $this->transport(), $this->tokenStore, $this->clock);
    }

    protected function connector(): Connector
    {
        $transport = $this->transport();

        return new Connector($transport, new TokenManager($this->config(), $transport, $this->tokenStore, $this->clock));
    }

    protected function storeValidToken(?string $openId = '123456789'): void
    {
        $this->tokenStore->put(TokenManager::storeKeyFor(self::API_KEY), new AccessToken(
            'stored-access-token',
            $this->clock->now()->modify('+10 days'),
            'stored-refresh-token',
            $this->clock->now()->modify('+170 days'),
            $openId,
        ));
    }

    protected function client(): CjClient
    {
        $factory = new HttpFactory();

        return CjClient::create($this->config(), $this->tokenStore, $this->http, $factory, $factory, $this->sleeper, $this->clock);
    }
}
