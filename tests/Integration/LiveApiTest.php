<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Integration;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Thayron\CjDropshipping\CjClient;
use Thayron\CjDropshipping\Config;
use Thayron\CjDropshipping\Criteria\ProductSearch;
use Thayron\CjDropshipping\Data\ProductInventory;
use Thayron\CjDropshipping\Enums\ProductFeature;

/**
 * Hits the real CJdropshipping API. Run with: CJ_API_KEY=... vendor/bin/phpunit --group live
 */
#[Group('live')]
final class LiveApiTest extends TestCase
{
    private static ?CjClient $client = null;

    protected function setUp(): void
    {
        $apiKey = getenv('CJ_API_KEY');

        if (! is_string($apiKey) || $apiKey === '') {
            $this->markTestSkipped('Set CJ_API_KEY to run the live CJdropshipping tests.');
        }

        // One shared client keeps a single access token (getAccessToken allows 1 call per second).
        self::$client ??= CjClient::create(new Config($apiKey));
    }

    public function test_lists_categories(): void
    {
        $categories = $this->client()->products()->categories();

        $this->assertNotEmpty($categories);
        $this->assertNotEmpty(array_filter($categories, fn ($category): bool => $category->level === 3 && $category->id !== null));
    }

    public function test_searches_products_with_features_and_loads_details(): void
    {
        $page = $this->client()->products()->search(
            ProductSearch::make()->keyword('phone case')->perPage(5)->withFeatures(ProductFeature::Description, ProductFeature::Category),
        );

        $this->assertNotEmpty($page->items);
        $this->assertArrayHasKey('description', $page->items[0]->raw(), 'The features parameter was not applied; check how listV2 expects the array.');

        $product = $this->client()->products()->find($page->items[0]->id);

        $this->assertSame($page->items[0]->id, $product->id);
        $this->assertNotEmpty($product->variants);
        $this->assertNotEmpty($product->variants[0]->inventories, 'product/query did not return variant inventories; stock must come from inventoryByProduct().');
        $this->assertInstanceOf(ProductInventory::class, $this->client()->products()->inventoryByProduct($product->id));
    }

    public function test_returns_open_id(): void
    {
        $this->assertNotSame('', $this->client()->openId());
    }

    private function client(): CjClient
    {
        return self::$client ?? throw new \LogicException('The live client was not initialized.');
    }
}
