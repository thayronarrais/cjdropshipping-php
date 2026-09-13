<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Resources;

use Generator;
use Thayron\CjDropshipping\Criteria\MyProductSearch;
use Thayron\CjDropshipping\Criteria\ProductSearch;
use Thayron\CjDropshipping\Data\Category;
use Thayron\CjDropshipping\Data\Inventory;
use Thayron\CjDropshipping\Data\MyProduct;
use Thayron\CjDropshipping\Data\Paginated;
use Thayron\CjDropshipping\Data\Product;
use Thayron\CjDropshipping\Data\ProductInventory;
use Thayron\CjDropshipping\Data\ProductSummary;
use Thayron\CjDropshipping\Data\Variant;
use Thayron\CjDropshipping\Data\Warehouse;
use Thayron\CjDropshipping\Exceptions\NotFoundException;
use Thayron\CjDropshipping\Http\Connector;
use Thayron\CjDropshipping\Support\Arr;

final class ProductResource
{
    public function __construct(private readonly Connector $connector) {}

    /**
     * @return list<Category>
     */
    public function categories(): array
    {
        return Category::flattenTree(self::listOf($this->connector->get('product/getCategory')));
    }

    /**
     * @return Paginated<ProductSummary>
     */
    public function search(ProductSearch $criteria): Paginated
    {
        $data = Arr::ensureArray($this->connector->get('product/listV2', $criteria->toQuery()), 'product search');
        $items = [];

        foreach (Arr::records($data, 'content') as $group) {
            foreach (Arr::records($group, 'productList') as $record) {
                $items[] = ProductSummary::fromArray($record);
            }
        }

        return Paginated::fromPage($data, $items);
    }

    /**
     * Iterate every result page (CJ caps listV2 at page 1000).
     *
     * @return Generator<int, ProductSummary>
     */
    public function searchAll(ProductSearch $criteria): Generator
    {
        while (true) {
            $page = $this->search($criteria);

            foreach ($page->items as $item) {
                yield $item;
            }

            if ($page->items === [] || ! $page->hasMorePages() || $criteria->page >= ProductSearch::MAX_PAGE) {
                return;
            }

            $criteria = $criteria->page($criteria->page + 1);
        }
    }

    public function find(string $productId): Product
    {
        return $this->findBy(['pid' => $productId]);
    }

    public function findBySku(string $productSku): Product
    {
        return $this->findBy(['productSku' => $productSku]);
    }

    public function findByVariantSku(string $variantSku): Product
    {
        return $this->findBy(['variantSku' => $variantSku]);
    }

    /**
     * @return list<Variant>
     */
    public function variants(string $productId, ?string $countryCode = null): array
    {
        return Variant::collect(self::listOf($this->connector->get('product/variant/query', [
            'pid' => $productId,
            'countryCode' => $countryCode,
        ])));
    }

    public function variant(string $variantId, bool $withInventory = true): Variant
    {
        $data = $this->connector->get('product/variant/queryByVid', [
            'vid' => $variantId,
            'features' => $withInventory ? 'enable_inventory' : null,
        ]);

        return Variant::fromArray(Arr::ensureArray($data, 'variant'));
    }

    /**
     * @return list<Inventory>
     */
    public function inventoryByVariant(string $variantId): array
    {
        return Inventory::collect(self::listOf($this->connector->get('product/stock/queryByVid', ['vid' => $variantId])));
    }

    /**
     * @param  string  $sku  Variant SKU or product SPU.
     * @return list<Inventory>
     */
    public function inventoryBySku(string $sku): array
    {
        return Inventory::collect(self::listOf($this->connector->get('product/stock/queryBySku', ['sku' => $sku])));
    }

    public function inventoryByProduct(string $productId): ProductInventory
    {
        return ProductInventory::fromArray(self::listOf($this->connector->get('product/stock/getInventoryByPid', ['pid' => $productId])));
    }

    /**
     * @return list<Warehouse>
     */
    public function warehouses(): array
    {
        $records = array_filter(self::listOf($this->connector->get('product/globalWarehouseList')), is_array(...));

        return array_values(array_map(Warehouse::fromArray(...), $records));
    }

    /**
     * @return Paginated<MyProduct>
     */
    public function myProducts(MyProductSearch $criteria): Paginated
    {
        $data = Arr::ensureArray($this->connector->get('product/myProduct/query', $criteria->toQuery()), 'my products');

        return Paginated::fromPage($data, array_map(MyProduct::fromArray(...), Arr::records($data, 'content')));
    }

    public function addToMyProducts(string $productId): bool
    {
        return $this->connector->post('product/addToMyProduct', ['productId' => $productId]) === true;
    }

    /**
     * @param  array<string, string>  $query
     */
    private function findBy(array $query): Product
    {
        $data = $this->connector->get('product/query', $query);

        if ($data === null) {
            throw new NotFoundException('CJdropshipping product not found.');
        }

        return Product::fromArray(Arr::ensureArray($data, 'product'));
    }

    /**
     * CJ returns `data: null` for empty collections.
     *
     * @return array<array-key, mixed>
     */
    private static function listOf(mixed $data): array
    {
        return is_array($data) ? $data : [];
    }
}
