<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Auth;

use Psr\Clock\ClockInterface;
use Psr\SimpleCache\CacheInterface;
use Thayron\CjDropshipping\Exceptions\UnexpectedResponseException;
use Thayron\CjDropshipping\Support\SystemClock;

final class Psr16TokenStore implements TokenStore
{
    public function __construct(
        private readonly CacheInterface $cache,
        private readonly ClockInterface $clock = new SystemClock(),
    ) {
    }

    public function get(string $key): ?AccessToken
    {
        $value = $this->cache->get($key);

        if (! is_array($value)) {
            return null;
        }

        try {
            return AccessToken::fromArray($value);
        } catch (UnexpectedResponseException) {
            return null;
        }
    }

    public function put(string $key, AccessToken $token): void
    {
        $ttl = $token->refreshTokenExpiresAt->getTimestamp() - $this->clock->now()->getTimestamp();

        $this->cache->set($key, $token->toArray(), max(1, $ttl));
    }

    public function forget(string $key): void
    {
        $this->cache->delete($key);
    }
}
