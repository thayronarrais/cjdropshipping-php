<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping;

use GuzzleHttp\Client as GuzzleClient;
use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use Psr\Clock\ClockInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Thayron\CjDropshipping\Auth\InMemoryTokenStore;
use Thayron\CjDropshipping\Auth\TokenManager;
use Thayron\CjDropshipping\Auth\TokenStore;
use Thayron\CjDropshipping\Http\Connector;
use Thayron\CjDropshipping\Http\NativeSleeper;
use Thayron\CjDropshipping\Http\Sleeper;
use Thayron\CjDropshipping\Http\Transport;
use Thayron\CjDropshipping\Resources\LogisticsResource;
use Thayron\CjDropshipping\Resources\ProductResource;
use Thayron\CjDropshipping\Resources\WebhookResource;
use Thayron\CjDropshipping\Support\SystemClock;

final class CjClient
{
    private ?ProductResource $products = null;

    private ?WebhookResource $webhooks = null;

    private ?LogisticsResource $logistics = null;

    public function __construct(
        private readonly Connector $connector,
        private readonly TokenManager $tokens,
    ) {}

    /**
     * Build a client, discovering any PSR-18/PSR-17 implementation that is not given.
     */
    public static function create(
        Config $config,
        ?TokenStore $tokenStore = null,
        ?ClientInterface $httpClient = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
        ?Sleeper $sleeper = null,
        ?ClockInterface $clock = null,
    ): self {
        $transport = new Transport(
            $config,
            $httpClient ?? self::discoverHttpClient($config),
            $requestFactory ?? Psr17FactoryDiscovery::findRequestFactory(),
            $streamFactory ?? Psr17FactoryDiscovery::findStreamFactory(),
            $sleeper ?? new NativeSleeper,
        );

        $tokens = new TokenManager($config, $transport, $tokenStore ?? new InMemoryTokenStore, $clock ?? new SystemClock);

        return new self(new Connector($transport, $tokens), $tokens);
    }

    public function products(): ProductResource
    {
        return $this->products ??= new ProductResource($this->connector);
    }

    public function webhooks(): WebhookResource
    {
        return $this->webhooks ??= new WebhookResource($this->connector);
    }

    public function logistics(): LogisticsResource
    {
        return $this->logistics ??= new LogisticsResource($this->connector);
    }

    /**
     * Call any CJ endpoint not covered by a resource and get its `data`.
     * Opt in to preserving decimal/exponent JSON numbers as their original text for exact validation.
     *
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $body
     */
    public function request(string $method, string $path, array $query = [], ?array $body = null, bool $preserveDecimals = false, bool $requireSuccessEnvelope = false): mixed
    {
        return $this->connector->request($method, $path, $query, $body, $preserveDecimals, $requireSuccessEnvelope);
    }

    /** Identify the configured credentials without exposing the key or making an HTTP request. */
    public function credentialFingerprint(): string
    {
        return $this->tokens->credentialFingerprint();
    }

    /**
     * The openId is the secret CJ uses to sign webhooks.
     */
    public function openId(): string
    {
        return $this->tokens->openId();
    }

    public function logout(): bool
    {
        return $this->tokens->logout();
    }

    private static function discoverHttpClient(Config $config): ClientInterface
    {
        if (class_exists(GuzzleClient::class)) {
            return new GuzzleClient([
                'timeout' => $config->timeout,
                'connect_timeout' => min(10.0, $config->timeout),
            ]);
        }

        return Psr18ClientDiscovery::find();
    }
}
