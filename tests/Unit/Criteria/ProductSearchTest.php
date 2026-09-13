<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Criteria;

use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Thayron\CjDropshipping\Criteria\MyProductSearch;
use Thayron\CjDropshipping\Criteria\ProductSearch;
use Thayron\CjDropshipping\Enums\ProductFeature;
use Thayron\CjDropshipping\Enums\ProductSort;
use Thayron\CjDropshipping\Enums\SortDirection;

final class ProductSearchTest extends TestCase
{
    public function test_default_query_only_has_pagination(): void
    {
        $this->assertSame(['page' => 1, 'size' => 20], ProductSearch::make()->toQuery());
    }

    public function test_builds_full_query(): void
    {
        $query = ProductSearch::make()
            ->keyword('yoga mat')
            ->category('cat-3')
            ->country('US')
            ->priceBetween('5.00', '20.00')
            ->orderBy(ProductSort::Price, SortDirection::Asc)
            ->withFeatures(ProductFeature::Description, ProductFeature::Category)
            ->page(3)
            ->perPage(50)
            ->toQuery();

        $this->assertSame([
            'keyWord' => 'yoga mat',
            'categoryId' => 'cat-3',
            'countryCode' => 'US',
            'startSellPrice' => '5.00',
            'endSellPrice' => '20.00',
            'orderBy' => 2,
            'sort' => 'asc',
            'features' => ['enable_description', 'enable_category'],
            'page' => 3,
            'size' => 50,
        ], $query);
    }

    public function test_is_immutable(): void
    {
        $original = ProductSearch::make();
        $changed = $original->keyword('hoodie')->page(2);

        $this->assertSame(['page' => 1, 'size' => 20], $original->toQuery());
        $this->assertSame(2, $changed->page);
    }

    public function test_rejects_page_above_cj_limit(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ProductSearch::make()->page(1001);
    }

    public function test_rejects_page_below_one(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ProductSearch::make()->page(0);
    }

    public function test_rejects_per_page_above_cj_limit(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ProductSearch::make()->perPage(101);
    }

    public function test_builds_my_product_query(): void
    {
        $query = MyProductSearch::make()
            ->keyword('CJWJWJYZ02543')
            ->category('cat-3')
            ->between(new DateTimeImmutable('2026-01-01 00:00:00'), new DateTimeImmutable('2026-01-31 23:59:59'))
            ->page(2)
            ->perPage(50)
            ->toQuery();

        $this->assertSame([
            'keyword' => 'CJWJWJYZ02543',
            'categoryId' => 'cat-3',
            'startAt' => '2026-01-01 00:00:00',
            'endAt' => '2026-01-31 23:59:59',
            'pageNum' => 2,
            'pageSize' => 50,
        ], $query);
    }

    public function test_my_product_search_rejects_invalid_per_page(): void
    {
        $this->expectException(InvalidArgumentException::class);

        MyProductSearch::make()->perPage(0);
    }
}
