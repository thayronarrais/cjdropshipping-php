<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Data;

use Thayron\CjDropshipping\Support\Arr;

final readonly class ProductSubscriptionResult
{
    /**
     * @param  list<string>  $successProductIds
     * @param  list<string>  $failedProductIds
     */
    public function __construct(
        public array $successProductIds = [],
        public array $failedProductIds = [],
        public ?bool $subscribeAll = null,
    ) {
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Arr::strings($data, 'successProductIds'),
            Arr::strings($data, 'failProductIds'),
            Arr::bool($data, 'subscribeAll'),
        );
    }

    public function merge(self $other): self
    {
        return new self(
            [...$this->successProductIds, ...$other->successProductIds],
            [...$this->failedProductIds, ...$other->failedProductIds],
            $other->subscribeAll ?? $this->subscribeAll,
        );
    }
}
