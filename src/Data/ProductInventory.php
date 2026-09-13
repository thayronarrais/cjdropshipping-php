<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Data;

use Thayron\CjDropshipping\Support\Arr;

final readonly class ProductInventory
{
    /**
     * @param  list<Inventory>  $warehouses  Product stock per warehouse.
     * @param  array<array-key, list<Inventory>>  $variants  Stock per variant id (numeric vids become int keys).
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        public array $warehouses,
        public array $variants,
        private array $raw = [],
    ) {}

    /**
     * @param  array<array-key, mixed>  $data  The `data` of product/stock/getInventoryByPid.
     */
    public static function fromArray(array $data): self
    {
        $variants = [];

        foreach (Arr::records($data, 'variantInventories') as $variant) {
            $vid = Arr::string($variant, 'vid');

            if ($vid !== null) {
                $variants[$vid] = Inventory::collect(Arr::records($variant, 'inventory'));
            }
        }

        return new self(Inventory::collect(Arr::records($data, 'inventories')), $variants, $data);
    }

    /**
     * @return list<Inventory>
     */
    public function forVariant(string $variantId): array
    {
        return $this->variants[$variantId] ?? [];
    }

    /**
     * @return array<array-key, mixed>
     */
    public function raw(): array
    {
        return $this->raw;
    }
}
