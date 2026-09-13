<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Criteria;

use DateTimeInterface;
use InvalidArgumentException;

/**
 * Criteria for product/myProduct/query.
 */
final readonly class MyProductSearch
{
    public const MAX_PER_PAGE = 100;

    private function __construct(
        public ?string $keyword = null,
        public ?string $categoryId = null,
        public ?string $startAt = null,
        public ?string $endAt = null,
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

    public function between(DateTimeInterface $start, DateTimeInterface $end): self
    {
        return $this->with(['startAt' => $start->format('Y-m-d H:i:s'), 'endAt' => $end->format('Y-m-d H:i:s')]);
    }

    public function page(int $page): self
    {
        if ($page < 1) {
            throw new InvalidArgumentException("The page must be at least 1, {$page} given.");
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
            'keyword' => $this->keyword,
            'categoryId' => $this->categoryId,
            'startAt' => $this->startAt,
            'endAt' => $this->endAt,
            'pageNum' => $this->page,
            'pageSize' => $this->perPage,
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
