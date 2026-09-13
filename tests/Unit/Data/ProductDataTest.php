<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Data;

use Thayron\CjDropshipping\Data\MyProduct;
use Thayron\CjDropshipping\Data\Product;
use Thayron\CjDropshipping\Data\ProductSummary;
use Thayron\CjDropshipping\Data\Variant;
use Thayron\CjDropshipping\Exceptions\UnexpectedResponseException;
use Thayron\CjDropshipping\Tests\TestCase;

final class ProductDataTest extends TestCase
{
    public function test_builds_product_with_variants_and_inventory(): void
    {
        $data = self::fixtureData('product-detail');
        $product = Product::fromArray($data);

        $this->assertSame('000B9312-456A-4D31-94BD-B083E2A198E8', $product->id);
        $this->assertSame('Small trailer model', $product->name);
        $this->assertSame('CJJJJTJT05843', $product->sku);
        $this->assertSame('<p>Metal trailer model</p>', $product->description);
        $this->assertSame('https://cf.cjdropshipping.com/quick/product/c1f9aae8.jpg', $product->mainImage);
        $this->assertCount(2, $product->images);
        $this->assertSame('87CF251F-8D11-4DE0-A154-9694D9858EB3', $product->categoryId);
        $this->assertSame('58.09', $product->sellPrice);
        $this->assertSame('1500.0', $product->weight);
        $this->assertSame('3', $product->status);
        $this->assertSame($data, $product->raw());

        $this->assertCount(1, $product->variants);
        $variant = $product->variants[0];
        $this->assertSame('D4057F56-3F09-4541-8461-9D76D014846D', $variant->id);
        $this->assertSame('Small trailer model Black', $variant->name);
        $this->assertSame('CJJJJTJT05843-Black', $variant->sku);
        $this->assertSame('Black-XXL', $variant->key);
        $this->assertSame('58.09', $variant->sellPrice);
        $this->assertSame('1580', $variant->weight);
        $this->assertSame('300', $variant->length);
        $this->assertSame(12912, $variant->inventories[0]->total);
    }

    public function test_product_images_accept_json_string_and_fall_back_to_main_image(): void
    {
        $fromString = Product::fromArray(['pid' => 'p-1', 'productImageSet' => '["a.jpg","b.jpg"]']);
        $fallback = Product::fromArray(['pid' => 'p-2', 'bigImage' => 'main.jpg']);

        $this->assertSame(['a.jpg', 'b.jpg'], $fromString->images);
        $this->assertSame(['main.jpg'], $fallback->images);
        $this->assertSame([], $fallback->variants);
    }

    public function test_product_requires_id(): void
    {
        $this->expectException(UnexpectedResponseException::class);

        Product::fromArray(['productNameEn' => 'No id']);
    }

    public function test_builds_variant_by_vid(): void
    {
        $variant = Variant::fromArray(self::fixtureData('variant-by-vid'));

        $this->assertSame('1371342252697325568', $variant->id);
        $this->assertSame('00006BC5-E1F5-4C65-BE2B-3FE0956DA21C', $variant->productId);
        $this->assertSame('https://cf.cjdropshipping.com/grey.jpg', $variant->image);
        $this->assertSame('3', $variant->sellPrice);
        $this->assertCount(1, $variant->inventories);
    }

    public function test_builds_product_summary(): void
    {
        $record = self::fixtureData('product-list-v2')['content'][0]['productList'][0];
        $summary = ProductSummary::fromArray($record);

        $this->assertSame('04A22450-67F0-4617-A132-E7AE7F8963B0', $summary->id);
        $this->assertSame('Personalized Belly-baring Cat Ear Hoody Coat', $summary->name);
        $this->assertSame('CJNSSYWY01847', $summary->sku);
        $this->assertSame('11.85', $summary->sellPrice);
        $this->assertSame(100, $summary->listedCount);
        $this->assertSame(500, $summary->warehouseInventory);
        $this->assertSame(1, $summary->verifiedWarehouse);
        $this->assertSame('Product description...', $summary->description);
    }

    public function test_builds_my_product(): void
    {
        $record = self::fixtureData('my-products')['content'][0];
        $myProduct = MyProduct::fromArray($record);

        $this->assertSame('01118E21-A8B9-45CE-A16C-75232FB8A14A', $myProduct->productId);
        $this->assertSame('7986724D-7214-4B4B-A184-493E7BD78F47', $myProduct->variantId);
        $this->assertSame('2.4', $myProduct->sellPrice);
        $this->assertSame(0, $myProduct->listedShopCount);
        $this->assertSame('2025-03-29T03:16:54+00:00', $myProduct->createdAt?->format(DATE_ATOM));
        $this->assertSame('530.0', $myProduct->packWeight);
    }
}
