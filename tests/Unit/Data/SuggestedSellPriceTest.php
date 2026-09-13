<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Data;

use PHPUnit\Framework\TestCase;
use Thayron\CjDropshipping\Data\Product;
use Thayron\CjDropshipping\Data\Variant;

final class SuggestedSellPriceTest extends TestCase
{
    public function test_maps_variant_suggested_sell_price(): void
    {
        $variant = Variant::fromArray(['vid' => 'v-1', 'variantSellPrice' => '3.47', 'variantSugSellPrice' => 27.51]);

        $this->assertSame('27.51', $variant->suggestedSellPrice);
    }

    public function test_maps_product_suggested_sell_price_range(): void
    {
        $product = Product::fromArray(['pid' => 'p-1', 'suggestSellPrice' => '0.97-4.08']);

        $this->assertSame('0.97-4.08', $product->suggestedSellPrice);
    }

    public function test_suggested_prices_default_to_null(): void
    {
        $this->assertNull(Variant::fromArray(['vid' => 'v-1'])->suggestedSellPrice);
        $this->assertNull(Product::fromArray(['pid' => 'p-1'])->suggestedSellPrice);
    }
}
