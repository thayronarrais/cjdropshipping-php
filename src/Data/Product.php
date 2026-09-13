<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Data;

use Thayron\CjDropshipping\Support\Arr;

final readonly class Product
{
    /**
     * @param  string|null  $description  HTML.
     * @param  list<string>  $images
     * @param  string|null  $sellPrice  USD.
     * @param  string|null  $weight  Grams.
     * @param  list<Variant>  $variants  Variants from product/query; CJ omits their inventories here — use ProductResource::inventoryByProduct() for stock.
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        public string $id,
        public ?string $name,
        public ?string $sku,
        public ?string $description,
        public ?string $mainImage,
        public array $images,
        public ?string $categoryId,
        public ?string $categoryName,
        public ?string $sellPrice,
        public ?string $weight,
        public ?string $status,
        public array $variants = [],
        private array $raw = [],
    ) {}

    /**
     * @param  array<array-key, mixed>  $data  The `data` of product/query.
     */
    public static function fromArray(array $data): self
    {
        $mainImage = Arr::string($data, 'bigImage');
        $images = Arr::strings($data, 'productImageSet');

        if ($images === [] && $mainImage !== null) {
            $images = [$mainImage];
        }

        return new self(
            Arr::requiredString($data, 'pid'),
            Arr::string($data, 'productNameEn'),
            Arr::string($data, 'productSku'),
            Arr::string($data, 'description'),
            $mainImage,
            $images,
            Arr::string($data, 'categoryId'),
            Arr::string($data, 'categoryName'),
            Arr::string($data, 'sellPrice'),
            Arr::string($data, 'productWeight'),
            Arr::string($data, 'status'),
            Variant::collect(Arr::records($data, 'variants')),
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
