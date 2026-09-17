<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit;

use Thayron\CjDropshipping\Auth\TokenManager;
use Thayron\CjDropshipping\CjClient;
use Thayron\CjDropshipping\Config;
use Thayron\CjDropshipping\Criteria\ProductSearch;
use Thayron\CjDropshipping\Resources\ProductResource;
use Thayron\CjDropshipping\Resources\WebhookResource;
use Thayron\CjDropshipping\Tests\TestCase;

final class CjClientTest extends TestCase
{
    public function test_exact_decimal_request_preserves_option_after_token_renewal(): void
    {
        $this->http->queueFixture('token')->queueError(1600001)->queueFixture('token')
            ->queueRaw('{"code":200,"data":{"orderAmount":4.25,"isSandbox":1}}');

        $this->assertSame(['orderAmount' => '4.25', 'isSandbox' => 1],
            $this->client()->request('GET', 'shopping/order/getOrderDetail', preserveDecimals: true));
    }

    public function test_credential_identity_is_stable_distinct_and_requires_no_token_or_http(): void
    {
        $first = $this->client()->credentialFingerprint();
        $same = $this->client()->credentialFingerprint();
        $other = CjClient::create(new Config('different-fixture-key'), httpClient: $this->http)->credentialFingerprint();

        $this->assertSame($first, $same);
        $this->assertNotSame($first, $other);
        $this->assertNotSame(self::API_KEY, $first);
        $this->assertEmpty($this->http->requests);
    }

    public function test_exposes_memoized_resources(): void
    {
        $client = $this->client();

        $this->assertInstanceOf(ProductResource::class, $client->products());
        $this->assertSame($client->products(), $client->products());
        $this->assertInstanceOf(WebhookResource::class, $client->webhooks());
        $this->assertSame($client->webhooks(), $client->webhooks());
    }

    public function test_searches_products_obtaining_a_token_first(): void
    {
        $this->http->queueFixture('token')->queueFixture('product-list-v2');

        $page = $this->client()->products()->search(ProductSearch::make());

        $this->assertCount(2, $page->items);
        $this->assertCount(2, $this->http->requests);
        $this->assertSame('/api2.0/v1/authentication/getAccessToken', $this->http->requests[0]->getUri()->getPath());
        $this->assertSame('fixture-access-token', $this->http->requests[1]->getHeaderLine('CJ-Access-Token'));
    }

    public function test_request_calls_any_endpoint(): void
    {
        $this->storeValidToken();
        $this->http->queueSuccess(['content' => []]);

        $data = $this->client()->request('POST', 'product/cjPackaging/query', body: ['page' => 1, 'size' => 10]);

        $this->assertSame(['content' => []], $data);
        $request = $this->http->lastRequest();
        $this->assertSame('/api2.0/v1/product/cjPackaging/query', $request->getUri()->getPath());
        $this->assertSame(['page' => 1, 'size' => 10], self::jsonBodyOf($request));
        $this->assertSame('stored-access-token', $request->getHeaderLine('CJ-Access-Token'));
    }

    public function test_returns_open_id(): void
    {
        $this->http->queueFixture('token');

        $this->assertSame('123456789', $this->client()->openId());
    }

    public function test_logs_out(): void
    {
        $this->storeValidToken();
        $this->http->queueSuccess(true);

        $this->assertTrue($this->client()->logout());
        $this->assertNull($this->tokenStore->get(TokenManager::storeKeyFor(self::API_KEY)));
    }

    public function test_create_discovers_http_client_without_sending_requests(): void
    {
        $this->assertInstanceOf(CjClient::class, CjClient::create(new Config('real-looking-key')));
    }
}
