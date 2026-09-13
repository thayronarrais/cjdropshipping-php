<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Resources;

use Thayron\CjDropshipping\Criteria\MyProductSearch;
use Thayron\CjDropshipping\Criteria\ProductSearch;
use Thayron\CjDropshipping\Data\ProductInventory;
use Thayron\CjDropshipping\Data\ProductSummary;
use Thayron\CjDropshipping\Exceptions\NotFoundException;
use Thayron\CjDropshipping\Resources\ProductResource;
use Thayron\CjDropshipping\Tests\TestCase;

final class ProductResourceTest extends TestCase
{
    private ProductResource $products;

    protected function setUp(): void
    {
        parent::setUp();

        $this->storeValidToken();
        $this->products = new ProductResource($this->connector());
    }

    public function test_lists_categories(): void
    {
        $this->http->queueFixture('categories');

        $categories = $this->products->categories();

        $this->assertCount(4, $categories);
        $this->assertRequest('GET', 'product/getCategory');
    }

    public function test_searches_products(): void
    {
        $this->http->queueFixture('product-list-v2');

        $page = $this->products->search(ProductSearch::make()->keyword('hoodie')->perPage(2));

        $this->assertCount(2, $page->items);
        $this->assertContainsOnlyInstancesOf(ProductSummary::class, $page->items);
        $this->assertSame('CJNSSYWY01847', $page->items[0]->sku);
        $this->assertSame(3, $page->total);
        $this->assertTrue($page->hasMorePages());
        $this->assertRequest('GET', 'product/listV2', ['keyWord' => 'hoodie', 'page' => '1', 'size' => '2']);
    }

    public function test_search_all_walks_every_page(): void
    {
        $this->http->queueFixture('product-list-v2')->queueSuccess([
            'pageSize' => 2,
            'pageNumber' => 2,
            'totalRecords' => 3,
            'totalPages' => 2,
            'content' => [['productList' => [['id' => 'last-product', 'nameEn' => 'Last', 'sku' => 'CJLAST']]]],
        ]);

        $products = iterator_to_array($this->products->searchAll(ProductSearch::make()->perPage(2)));

        $this->assertCount(3, $products);
        $this->assertSame('last-product', $products[2]->id);
        $this->assertCount(2, $this->http->requests);
        $this->assertSame('2', self::queryOf($this->http->lastRequest())['page']);
    }

    public function test_search_all_stops_on_empty_page(): void
    {
        $this->http->queueSuccess(['pageSize' => 20, 'pageNumber' => 1, 'totalRecords' => 0, 'totalPages' => 5, 'content' => []]);

        $this->assertSame([], iterator_to_array($this->products->searchAll(ProductSearch::make())));
        $this->assertCount(1, $this->http->requests);
    }

    public function test_finds_product_by_id_sku_and_variant_sku(): void
    {
        $this->http->queueFixture('product-detail')->queueFixture('product-detail')->queueFixture('product-detail');

        $this->assertSame('000B9312-456A-4D31-94BD-B083E2A198E8', $this->products->find('000B9312-456A-4D31-94BD-B083E2A198E8')->id);
        $this->assertSame(['pid' => '000B9312-456A-4D31-94BD-B083E2A198E8'], self::queryOf($this->http->requests[0]));

        $this->products->findBySku('CJJJJTJT05843');
        $this->assertSame(['productSku' => 'CJJJJTJT05843'], self::queryOf($this->http->requests[1]));

        $this->products->findByVariantSku('CJJJJTJT05843-Black');
        $this->assertRequest('GET', 'product/query', ['variantSku' => 'CJJJJTJT05843-Black']);
    }

    public function test_find_throws_not_found(): void
    {
        $this->http->queueError(1602001, 'Product not found');

        $this->expectException(NotFoundException::class);

        $this->products->find('missing');
    }

    public function test_find_throws_not_found_when_data_is_null(): void
    {
        $this->http->queueSuccess(null);

        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessage('CJdropshipping product not found.');

        $this->products->find('missing');
    }

    public function test_lists_variants_of_a_product(): void
    {
        $variant = self::fixtureData('variant-by-vid');
        $this->http->queueSuccess([$variant])->queueSuccess([$variant]);

        $this->assertSame('1371342252697325568', $this->products->variants('p-1', 'US')[0]->id);
        $this->assertSame(['pid' => 'p-1', 'countryCode' => 'US'], self::queryOf($this->http->requests[0]));

        $this->products->variants('p-1');
        $this->assertRequest('GET', 'product/variant/query', ['pid' => 'p-1']);
    }

    public function test_finds_variant_with_inventory(): void
    {
        $this->http->queueFixture('variant-by-vid')->queueFixture('variant-by-vid');

        $variant = $this->products->variant('1371342252697325568');

        $this->assertCount(1, $variant->inventories);
        $this->assertSame(['vid' => '1371342252697325568', 'features' => 'enable_inventory'], self::queryOf($this->http->requests[0]));

        $this->products->variant('1371342252697325568', withInventory: false);
        $this->assertRequest('GET', 'product/variant/queryByVid', ['vid' => '1371342252697325568']);
    }

    public function test_reads_inventory_by_variant(): void
    {
        $this->http->queueFixture('stock-by-vid');

        $inventories = $this->products->inventoryByVariant('7874B45D-E971-4DC8-8F59-40530B0F6B77');

        $this->assertSame(10877, $inventories[0]->total);
        $this->assertRequest('GET', 'product/stock/queryByVid', ['vid' => '7874B45D-E971-4DC8-8F59-40530B0F6B77']);
    }

    public function test_reads_inventory_by_sku(): void
    {
        $this->http->queueFixture('stock-by-sku');

        $this->assertCount(2, $this->products->inventoryBySku('CJDS2012593'));
        $this->assertRequest('GET', 'product/stock/queryBySku', ['sku' => 'CJDS2012593']);
    }

    public function test_reads_inventory_by_product(): void
    {
        $this->http->queueFixture('stock-by-pid');

        $inventory = $this->products->inventoryByProduct('1444929719182168064');

        $this->assertInstanceOf(ProductInventory::class, $inventory);
        $this->assertArrayHasKey('1796078021431009280', $inventory->variants);
        $this->assertRequest('GET', 'product/stock/getInventoryByPid', ['pid' => '1444929719182168064']);
    }

    public function test_empty_inventory_data_returns_empty_list(): void
    {
        $this->http->queueSuccess(null);

        $this->assertSame([], $this->products->inventoryBySku('CJ-NO-STOCK'));
    }

    public function test_lists_warehouses(): void
    {
        $this->http->queueFixture('warehouses');

        $this->assertSame('China Warehouse', $this->products->warehouses()[0]->name);
        $this->assertRequest('GET', 'product/globalWarehouseList');
    }

    public function test_lists_warehouses_with_code_zero_success_envelope(): void
    {
        $this->http->queueJson([
            'success' => true,
            'code' => 0,
            'message' => null,
            'data' => [
                ['areaCn' => '中国仓', 'areaEn' => 'China Warehouse', 'areaId' => 1, 'countryCode' => 'CN', 'nameEn' => 'China', 'valueEn' => 'CN', 'disabled' => false, 'id' => '1'],
            ],
            'requestId' => 'test-request-id',
        ]);

        $this->assertSame('China Warehouse', $this->products->warehouses()[0]->name);
        $this->assertRequest('GET', 'product/globalWarehouseList');
    }

    public function test_lists_my_products(): void
    {
        $this->http->queueFixture('my-products');

        $page = $this->products->myProducts(MyProductSearch::make()->keyword('CJWJWJJM00719'));

        $this->assertSame('01118E21-A8B9-45CE-A16C-75232FB8A14A', $page->items[0]->productId);
        $this->assertFalse($page->hasMorePages());
        $this->assertRequest('GET', 'product/myProduct/query', ['keyword' => 'CJWJWJJM00719', 'pageNum' => '1', 'pageSize' => '20']);
    }

    public function test_adds_product_to_my_products(): void
    {
        $this->http->queueSuccess(true);

        $this->assertTrue($this->products->addToMyProducts('1658748072937136128'));

        $this->assertRequest('POST', 'product/addToMyProduct');
        $this->assertSame(['productId' => '1658748072937136128'], self::jsonBodyOf($this->http->lastRequest()));
    }

    /**
     * @param  array<string, string>  $query
     */
    private function assertRequest(string $method, string $path, array $query = []): void
    {
        $request = $this->http->lastRequest();

        $this->assertSame($method, $request->getMethod());
        $this->assertSame('/api2.0/v1/'.$path, $request->getUri()->getPath());
        $this->assertSame($query, self::queryOf($request));
    }
}
