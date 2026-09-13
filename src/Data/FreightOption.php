<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Data;

use Thayron\CjDropshipping\Support\Arr;

final readonly class FreightOption
{
    /**
     * @param  string  $name  CJ logistic name, used as the shipping method when ordering.
     * @param  string|null  $priceUsd  Shipping cost, USD.
     * @param  string|null  $priceCny  Shipping cost, CNY.
     * @param  string|null  $aging  Delivery time in days, e.g. "7-12".
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        public string $name,
        public ?string $priceUsd,
        public ?string $priceCny,
        public ?string $aging,
        private array $raw = [],
    ) {}

    /**
     * @param  array<array-key, mixed>  $data  One item of logistic/freightCalculate `data`.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Arr::requiredString($data, 'logisticName'),
            Arr::string($data, 'logisticPrice'),
            Arr::string($data, 'logisticPriceCN'),
            Arr::string($data, 'logisticAging'),
            $data,
        );
    }

    /**
     * Options without a logistic name are skipped.
     *
     * @param  array<array-key, mixed>  $records
     * @return list<self>
     */
    public static function collect(array $records): array
    {
        $options = [];

        foreach ($records as $record) {
            if (is_array($record) && Arr::string($record, 'logisticName') !== null && Arr::string($record, 'logisticName') !== '') {
                $options[] = self::fromArray($record);
            }
        }

        return $options;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function raw(): array
    {
        return $this->raw;
    }
}
