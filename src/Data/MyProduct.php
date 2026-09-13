<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Data;

use DateTimeImmutable;
use Thayron\CjDropshipping\Support\Arr;

final readonly class MyProduct
{
    /**
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        public string $productId,
        public ?string $variantId,
        public ?string $name,
        public ?string $sku,
        public ?string $image,
        public ?string $sellPrice,
        public ?int $listedShopCount,
        public ?DateTimeImmutable $createdAt,
        public ?string $weight,
        public ?string $packWeight,
        private array $raw = [],
    ) {
    }

    /**
     * @param  array<array-key, mixed>  $data  One item of myProduct/query `content`.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Arr::requiredString($data, 'productId'),
            Arr::string($data, 'vid'),
            Arr::string($data, 'nameEn'),
            Arr::string($data, 'sku'),
            Arr::string($data, 'bigImage'),
            Arr::string($data, 'sellPrice'),
            Arr::int($data, 'listedShopNum'),
            Arr::dateFromMilliseconds($data, 'createAt'),
            Arr::string($data, 'weight'),
            Arr::string($data, 'packWeight'),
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
