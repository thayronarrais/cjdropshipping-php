<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Data;

use Thayron\CjDropshipping\Support\Arr;

/**
 * @template T
 */
final readonly class Paginated
{
    /**
     * @param  list<T>  $items
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public int $total,
        public int $totalPages,
        private array $raw = [],
    ) {
    }

    /**
     * @template TItem
     *
     * @param  array<array-key, mixed>  $data  CJ page object (pageNumber, pageSize, totalRecords, totalPages).
     * @param  list<TItem>  $items
     * @return self<TItem>
     */
    public static function fromPage(array $data, array $items): self
    {
        return new self(
            $items,
            Arr::int($data, 'pageNumber') ?? 1,
            Arr::int($data, 'pageSize') ?? count($items),
            Arr::int($data, 'totalRecords') ?? count($items),
            Arr::int($data, 'totalPages') ?? 1,
            $data,
        );
    }

    public function hasMorePages(): bool
    {
        return $this->page < $this->totalPages;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function raw(): array
    {
        return $this->raw;
    }
}
