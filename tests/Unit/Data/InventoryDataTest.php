<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Data;

use Thayron\CjDropshipping\Data\Category;
use Thayron\CjDropshipping\Data\Inventory;
use Thayron\CjDropshipping\Data\Paginated;
use Thayron\CjDropshipping\Data\ProductInventory;
use Thayron\CjDropshipping\Data\Warehouse;
use Thayron\CjDropshipping\Tests\TestCase;

final class InventoryDataTest extends TestCase
{
    public function test_flattens_category_tree(): void
    {
        $categories = Category::flattenTree(self::fixtureData('categories'));

        $this->assertCount(4, $categories);
        $this->assertEquals(new Category(null, 'Computer & Office', 1, null), $categories[0]);
        $this->assertEquals(new Category(null, 'Office Electronics', 2, 'Computer & Office'), $categories[1]);
        $this->assertEquals(new Category('2252588B-72E3-4397-8C92-7D9967161084', 'Office & School Supplies', 3, 'Office Electronics'), $categories[2]);
        $this->assertSame('Printers', $categories[3]->name);
    }

    public function test_builds_warehouse(): void
    {
        $records = self::fixtureData('warehouses');
        $warehouse = Warehouse::fromArray($records[1]);

        $this->assertSame('2', $warehouse->id);
        $this->assertSame('US Warehouse', $warehouse->name);
        $this->assertSame('US', $warehouse->countryCode);
        $this->assertSame('United States', $warehouse->countryName);
        $this->assertTrue($warehouse->disabled);
        $this->assertSame($records[1], $warehouse->raw());
    }

    public function test_builds_inventory_from_warehouse_format(): void
    {
        $inventories = Inventory::collect(self::fixtureData('stock-by-sku'));

        $this->assertCount(2, $inventories);
        $this->assertSame('US', $inventories[1]->countryCode);
        $this->assertSame(36, $inventories[1]->total);
        $this->assertSame(36, $inventories[1]->cjInventory);
        $this->assertSame(0, $inventories[1]->factoryInventory);
        $this->assertSame('2', $inventories[1]->warehouseId);
        $this->assertSame('US Warehouse', $inventories[1]->warehouseName);
        $this->assertNull($inventories[1]->verifiedWarehouse);
    }

    public function test_builds_inventory_from_variant_format(): void
    {
        $inventory = Inventory::fromArray(['countryCode' => 'CN', 'totalInventory' => 12912, 'cjInventory' => 0, 'factoryInventory' => 12912, 'verifiedWarehouse' => 2]);

        $this->assertSame(12912, $inventory->total);
        $this->assertSame(12912, $inventory->factoryInventory);
        $this->assertSame(2, $inventory->verifiedWarehouse);
        $this->assertNull($inventory->warehouseId);
    }

    public function test_builds_product_inventory(): void
    {
        $inventory = ProductInventory::fromArray(self::fixtureData('stock-by-pid'));

        $this->assertCount(1, $inventory->warehouses);
        $this->assertSame(264, $inventory->warehouses[0]->total);
        $this->assertCount(1, $inventory->variants);
        $this->assertArrayHasKey('1796078021431009280', $inventory->variants);
        $this->assertSame(10044, $inventory->variants['1796078021431009280'][0]->total);
    }

    public function test_reads_inventory_for_variant(): void
    {
        $inventory = ProductInventory::fromArray(self::fixtureData('stock-by-pid'));

        $this->assertSame(10044, $inventory->forVariant('1796078021431009280')[0]->total);
        $this->assertSame([], $inventory->forVariant('unknown-vid'));
    }

    public function test_paginates(): void
    {
        $data = ['pageNumber' => 1, 'pageSize' => 20, 'totalRecords' => 45, 'totalPages' => 3, 'content' => []];
        $page = Paginated::fromPage($data, ['a', 'b']);

        $this->assertSame(['a', 'b'], $page->items);
        $this->assertSame(1, $page->page);
        $this->assertSame(20, $page->perPage);
        $this->assertSame(45, $page->total);
        $this->assertSame(3, $page->totalPages);
        $this->assertTrue($page->hasMorePages());
        $this->assertSame($data, $page->raw());
        $this->assertFalse(Paginated::fromPage(['pageNumber' => 3, 'totalPages' => 3], [])->hasMorePages());
    }
}
