<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Data;

use Thayron\CjDropshipping\Support\Arr;

final readonly class Warehouse
{
    /**
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        public ?string $id,
        public ?string $name,
        public ?string $countryCode,
        public ?string $countryName,
        public bool $disabled,
        private array $raw = [],
    ) {
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Arr::string($data, 'areaId') ?? Arr::string($data, 'id'),
            Arr::string($data, 'areaEn'),
            Arr::string($data, 'countryCode'),
            Arr::string($data, 'nameEn'),
            Arr::bool($data, 'disabled') ?? false,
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
