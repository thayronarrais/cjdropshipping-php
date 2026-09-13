<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Data;

use Thayron\CjDropshipping\Support\Arr;

final readonly class Variant
{
    /**
     * @param  string|null  $key  Option values joined by "-", e.g. "Black-XXL".
     * @param  string|null  $weight  Grams.
     * @param  string|null  $length  Millimeters.
     * @param  string|null  $sellPrice  USD.
     * @param  list<Inventory>  $inventories  Only filled by variant/queryByVid with inventory enabled; empty when loaded through product/query.
     * @param  array<array-key, mixed>  $raw
     * @param  string|null  $suggestedSellPrice  CJ suggested retail price, USD.
     */
    public function __construct(
        public string $id,
        public ?string $productId,
        public ?string $name,
        public ?string $sku,
        public ?string $barcode,
        public ?string $key,
        public ?string $image,
        public ?string $weight,
        public ?string $length,
        public ?string $width,
        public ?string $height,
        public ?string $sellPrice,
        public array $inventories = [],
        private array $raw = [],
        public ?string $suggestedSellPrice = null,
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Arr::requiredString($data, 'vid'),
            Arr::string($data, 'pid'),
            Arr::string($data, 'variantNameEn') ?? Arr::string($data, 'variantName'),
            Arr::string($data, 'variantSku'),
            Arr::string($data, 'barcode'),
            Arr::string($data, 'variantKey'),
            Arr::string($data, 'variantImage'),
            Arr::string($data, 'variantWeight'),
            Arr::string($data, 'variantLength'),
            Arr::string($data, 'variantWidth'),
            Arr::string($data, 'variantHeight'),
            Arr::string($data, 'variantSellPrice'),
            Inventory::collect(Arr::records($data, 'inventories')),
            $data,
            Arr::string($data, 'variantSugSellPrice'),
        );
    }

    /**
     * @param  array<array-key, mixed>  $records
     * @return list<self>
     */
    public static function collect(array $records): array
    {
        return array_values(array_map(self::fromArray(...), array_filter($records, is_array(...))));
    }

    /**
     * @return array<array-key, mixed>
     */
    public function raw(): array
    {
        return $this->raw;
    }
}
