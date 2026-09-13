<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Data;

use Thayron\CjDropshipping\Support\Arr;

/**
 * Stock level in one country/warehouse. Normalizes both CJ inventory formats.
 */
final readonly class Inventory
{
    /**
     * @param  int|null  $verifiedWarehouse  1 = verified, 2 = unverified.
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        public ?string $countryCode,
        public int $total,
        public ?int $cjInventory,
        public ?int $factoryInventory,
        public ?int $verifiedWarehouse,
        public ?string $warehouseId,
        public ?string $warehouseName,
        private array $raw = [],
    ) {
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Arr::string($data, 'countryCode'),
            Arr::int($data, 'totalInventoryNum') ?? Arr::int($data, 'totalInventory') ?? 0,
            Arr::int($data, 'cjInventoryNum') ?? Arr::int($data, 'cjInventory'),
            Arr::int($data, 'factoryInventoryNum') ?? Arr::int($data, 'factoryInventory'),
            Arr::int($data, 'verifiedWarehouse'),
            Arr::string($data, 'areaId'),
            Arr::string($data, 'areaEn'),
            $data,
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
