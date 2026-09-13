<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Data;

use Thayron\CjDropshipping\Support\Arr;

final readonly class SubscribedProduct
{
    /**
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        public string $productId,
        public ?string $sku,
        public ?string $name,
        public ?string $image,
        public ?bool $subscribed,
        public ?string $reason,
        public ?string $createdAt,
        private array $raw = [],
    ) {
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Arr::requiredString($data, 'productId'),
            Arr::string($data, 'sku'),
            Arr::string($data, 'productName'),
            Arr::string($data, 'productImage'),
            Arr::bool($data, 'status'),
            Arr::string($data, 'reason'),
            Arr::string($data, 'createAt'),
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
