<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Resources;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Thayron\CjDropshipping\Criteria\WebhookSettings;
use Thayron\CjDropshipping\Enums\WebhookTopic;
use Thayron\CjDropshipping\Resources\WebhookResource;
use Thayron\CjDropshipping\Tests\TestCase;

final class WebhookResourceTest extends TestCase
{
    private WebhookResource $webhooks;

    protected function setUp(): void
    {
        parent::setUp();

        $this->storeValidToken();
        $this->webhooks = new WebhookResource($this->connector());
    }

    public function test_configures_topics_and_cancels_the_rest(): void
    {
        $this->http->queueSuccess(true);

        $settings = WebhookSettings::make()
            ->product('https://shop.example.com/cj/webhook')
            ->stock('https://shop.example.com/cj/webhook')
            ->order('https://shop.example.com/cj/orders')
            ->cancel(WebhookTopic::Order);

        $this->assertTrue($this->webhooks->configure($settings));

        $request = $this->http->lastRequest();
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/api2.0/v1/webhook/set', $request->getUri()->getPath());
        $this->assertSame([
            'product' => ['type' => 'ENABLE', 'callbackUrls' => ['https://shop.example.com/cj/webhook']],
            'stock' => ['type' => 'ENABLE', 'callbackUrls' => ['https://shop.example.com/cj/webhook']],
            'order' => ['type' => 'CANCEL', 'callbackUrls' => []],
            'logistics' => ['type' => 'CANCEL', 'callbackUrls' => []],
        ], self::jsonBodyOf($request));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidCallbackUrls(): array
    {
        return [
            'http' => ['http://shop.example.com/cj/webhook'],
            'localhost' => ['https://localhost/cj/webhook'],
            'loopback' => ['https://127.0.0.1/cj/webhook'],
            'not a url' => ['cj-webhook'],
        ];
    }

    #[DataProvider('invalidCallbackUrls')]
    public function test_rejects_non_public_https_callback_urls(string $url): void
    {
        $this->expectException(InvalidArgumentException::class);

        WebhookSettings::make()->product($url);
    }

    public function test_subscribes_products_in_batches_of_100(): void
    {
        $productIds = array_map(fn (int $number): string => "p-{$number}", range(1, 250));
        $productIds[] = 'p-1';

        $this->http
            ->queueSuccess(['successProductIds' => ['p-1'], 'failProductIds' => [], 'subscribeAll' => false])
            ->queueSuccess(['successProductIds' => ['p-101'], 'failProductIds' => ['p-150'], 'subscribeAll' => false])
            ->queueSuccess(['successProductIds' => ['p-201'], 'failProductIds' => [], 'subscribeAll' => false]);

        $result = $this->webhooks->subscribeProducts($productIds);

        $this->assertSame(['p-1', 'p-101', 'p-201'], $result->successProductIds);
        $this->assertSame(['p-150'], $result->failedProductIds);
        $this->assertFalse($result->subscribeAll);
        $this->assertCount(3, $this->http->requests);
        $this->assertCount(100, self::jsonBodyOf($this->http->requests[0])['productIds']);
        $this->assertCount(50, self::jsonBodyOf($this->http->requests[2])['productIds']);
        $this->assertSame('/api2.0/v1/webhook/product/subscribe', $this->http->lastRequest()->getUri()->getPath());
    }

    public function test_subscribing_no_products_sends_nothing(): void
    {
        $result = $this->webhooks->subscribeProducts([]);

        $this->assertSame([], $result->successProductIds);
        $this->assertSame([], $this->http->requests);
    }

    public function test_toggles_subscribe_all(): void
    {
        $this->http->queueSuccess(['successProductIds' => [], 'failProductIds' => [], 'subscribeAll' => true]);

        $this->assertTrue($this->webhooks->subscribeAll()->subscribeAll);
        $this->assertSame(['subscribeAll' => true], self::jsonBodyOf($this->http->lastRequest()));
    }

    public function test_unsubscribes_products_in_batches(): void
    {
        $productIds = array_map(fn (int $number): string => "p-{$number}", range(1, 150));
        $this->http->queueSuccess(true)->queueSuccess(true);

        $this->assertTrue($this->webhooks->unsubscribeProducts($productIds));

        $this->assertCount(2, $this->http->requests);
        $this->assertSame('/api2.0/v1/webhook/product/unsubscribe', $this->http->lastRequest()->getUri()->getPath());
        $this->assertCount(50, self::jsonBodyOf($this->http->lastRequest())['productIds']);
    }

    public function test_unsubscribe_reports_failure_of_any_batch(): void
    {
        $productIds = array_map(fn (int $number): string => "p-{$number}", range(1, 150));
        $this->http->queueSuccess(false)->queueSuccess(true);

        $this->assertFalse($this->webhooks->unsubscribeProducts($productIds));
        $this->assertCount(2, $this->http->requests);
    }

    public function test_lists_subscribed_products(): void
    {
        $this->http->queueFixture('subscribed-products');

        $page = $this->webhooks->subscribedProducts('123456');

        $this->assertSame('1952652478987366401', $page->items[0]->productId);
        $this->assertSame('Wireless Bluetooth Headphone', $page->items[0]->name);
        $this->assertTrue($page->items[0]->subscribed);
        $this->assertSame('/api2.0/v1/webhook/product/subscribe/list', $this->http->lastRequest()->getUri()->getPath());
        $this->assertSame(['shopId' => '123456', 'pageNum' => '1', 'pageSize' => '20'], self::queryOf($this->http->lastRequest()));
    }

    public function test_subscribed_products_rejects_page_size_above_limit(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->webhooks->subscribedProducts('123456', perPage: 201);
    }
}
