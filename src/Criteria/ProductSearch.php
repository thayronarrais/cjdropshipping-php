<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Criteria;

use InvalidArgumentException;
use Thayron\CjDropshipping\Enums\ProductFeature;
use Thayron\CjDropshipping\Enums\ProductSort;
use Thayron\CjDropshipping\Enums\SortDirection;

/**
 * Criteria for product/listV2.
 */
final readonly class ProductSearch
{
    public const MAX_PAGE = 1000;

    public const MAX_PER_PAGE = 100;

    /**
     * @param  list<ProductFeature>  $features
     */
    private function __construct(
        public ?string $keyword = null,
        public ?string $categoryId = null,
        public ?string $countryCode = null,
        public ?string $minPrice = null,
        public ?string $maxPrice = null,
        public ?ProductSort $sort = null,
        public SortDirection $direction = SortDirection::Desc,
        public array $features = [],
        public int $page = 1,
        public int $perPage = 20,
    ) {
    }

    public static function make(): self
    {
        return new self();
    }

    public function keyword(string $keyword): self
    {
        return $this->with(['keyword' => $keyword]);
    }

    public function category(string $categoryId): self
    {
        return $this->with(['categoryId' => $categoryId]);
    }

    public function country(string $countryCode): self
    {
        return $this->with(['countryCode' => strtoupper($countryCode)]);
    }

    public function priceBetween(?string $min, ?string $max): self
    {
        return $this->with(['minPrice' => $min, 'maxPrice' => $max]);
    }

    public function orderBy(ProductSort $sort, SortDirection $direction = SortDirection::Desc): self
    {
        return $this->with(['sort' => $sort, 'direction' => $direction]);
    }

    public function withFeatures(ProductFeature ...$features): self
    {
        return $this->with(['features' => array_values($features)]);
    }

    public function page(int $page): self
    {
        if ($page < 1 || $page > self::MAX_PAGE) {
            throw new InvalidArgumentException(sprintf('The page must be between 1 and %d, %d given.', self::MAX_PAGE, $page));
        }

        return $this->with(['page' => $page]);
    }

    public function perPage(int $perPage): self
    {
        if ($perPage < 1 || $perPage > self::MAX_PER_PAGE) {
            throw new InvalidArgumentException(sprintf('Results per page must be between 1 and %d, %d given.', self::MAX_PER_PAGE, $perPage));
        }

        return $this->with(['perPage' => $perPage]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toQuery(): array
    {
        return array_filter([
            'keyWord' => $this->keyword,
            'categoryId' => $this->categoryId,
            'countryCode' => $this->countryCode,
            'startSellPrice' => $this->minPrice,
            'endSellPrice' => $this->maxPrice,
            'orderBy' => $this->sort?->value,
            'sort' => $this->sort !== null ? $this->direction->value : null,
            'features' => $this->features === []
                ? null
                : array_map(fn (ProductFeature $feature): string => $feature->value, $this->features),
            'page' => $this->page,
            'size' => $this->perPage,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function with(array $changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }
}
