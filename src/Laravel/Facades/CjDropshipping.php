<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use Thayron\CjDropshipping\CjClient;

/**
 * @method static \Thayron\CjDropshipping\Resources\ProductResource products()
 * @method static \Thayron\CjDropshipping\Resources\WebhookResource webhooks()
 * @method static mixed request(string $method, string $path, array<string, mixed> $query = [], array<string, mixed>|null $body = null)
 * @method static string openId()
 * @method static bool logout()
 *
 * @see CjClient
 */
final class CjDropshipping extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return CjClient::class;
    }
}
