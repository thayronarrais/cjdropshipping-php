<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Data;

use Thayron\CjDropshipping\Support\Arr;

final readonly class ProductSummary
{
    /**
     * @param  string|null  $description  Only present when searching with ProductFeature::Description.
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        public string $id,
        public ?string $name,
        public ?string $sku,
        public ?string $image,
        public ?string $sellPrice,
        public ?string $categoryId,
        public ?int $listedCount,
        public ?int $warehouseInventory,
        public ?int $verifiedWarehouse,
        public ?string $description,
        private array $raw = [],
    ) {
    }

    /**
     * @param  array<array-key, mixed>  $data  One item of listV2 `productList`.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Arr::requiredString($data, 'id'),
            Arr::string($data, 'nameEn'),
            Arr::string($data, 'sku'),
            Arr::string($data, 'bigImage'),
            Arr::string($data, 'sellPrice'),
            Arr::string($data, 'categoryId'),
            Arr::int($data, 'listedNum'),
            Arr::int($data, 'warehouseInventoryNum'),
            Arr::int($data, 'verifiedWarehouse'),
            Arr::string($data, 'description'),
            $data,
        );
    }

    /**
     * @return array<array-key, mixed>
     */
    public function raw(): array
    {
        return $this->raw;
    }
}
