<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Thayron\CjDropshipping\Config;

final class ConfigTest extends TestCase
{
    public function test_uses_sensible_defaults(): void
    {
        $config = new Config('my-api-key');

        $this->assertSame('my-api-key', $config->apiKey);
        $this->assertSame('https://developers.cjdropshipping.com/api2.0/v1/', $config->baseUri);
        $this->assertSame(30.0, $config->timeout);
        $this->assertSame(2, $config->maxRetries);
        $this->assertSame(1000, $config->retryBaseDelayMs);
    }

    public function test_rejects_empty_api_key(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Config('');
    }

    public function test_rejects_negative_retry_settings(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Config('my-api-key', maxRetries: -1);
    }

    public function test_rejects_non_positive_timeout(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Config('my-api-key', timeout: 0.0);
    }

    public function test_rejects_non_https_base_uri(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Config('my-api-key', baseUri: 'http://developers.cjdropshipping.com/api2.0/v1/');
    }
}
