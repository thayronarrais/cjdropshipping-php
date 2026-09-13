<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Auth;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Thayron\CjDropshipping\Auth\AccessToken;
use Thayron\CjDropshipping\Auth\InMemoryTokenStore;
use Thayron\CjDropshipping\Auth\Psr16TokenStore;
use Thayron\CjDropshipping\Auth\TokenStore;
use Thayron\CjDropshipping\Tests\TestCase;

final class TokenStoreTest extends TestCase
{
    public function test_in_memory_store_puts_gets_and_forgets(): void
    {
        $this->assertStoreWorks(new InMemoryTokenStore());
    }

    public function test_psr16_store_puts_gets_and_forgets(): void
    {
        $this->assertStoreWorks(new Psr16TokenStore(new Repository(new ArrayStore()), $this->clock));
    }

    public function test_psr16_store_ignores_corrupted_entries(): void
    {
        $cache = new Repository(new ArrayStore());
        $cache->set('token-key', ['accessToken' => 'only-this']);

        $this->assertNull((new Psr16TokenStore($cache, $this->clock))->get('token-key'));
    }

    private function assertStoreWorks(TokenStore $store): void
    {
        $token = AccessToken::fromApiResponse(self::fixtureData('token'));

        $this->assertNull($store->get('token-key'));

        $store->put('token-key', $token);
        $this->assertEquals($token, $store->get('token-key'));

        $store->forget('token-key');
        $this->assertNull($store->get('token-key'));
    }
}
