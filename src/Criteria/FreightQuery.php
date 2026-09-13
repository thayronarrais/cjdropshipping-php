<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Criteria;

use InvalidArgumentException;

/**
 * Criteria for logistic/freightCalculate.
 */
final readonly class FreightQuery
{
    /**
     * @param  list<array{vid: string, quantity: int}>  $products
     */
    private function __construct(
        public string $fromCountryCode,
        public string $toCountryCode,
        public array $products = [],
    ) {}

    public static function make(string $fromCountryCode, string $toCountryCode): self
    {
        return new self(self::countryCode($fromCountryCode), self::countryCode($toCountryCode));
    }

    public function product(string $variantId, int $quantity = 1): self
    {
        if ($variantId === '') {
            throw new InvalidArgumentException('The variant id cannot be empty.');
        }

        if ($quantity < 1) {
            throw new InvalidArgumentException(sprintf('The quantity must be at least 1, %d given.', $quantity));
        }

        return new self($this->fromCountryCode, $this->toCountryCode, [...$this->products, ['vid' => $variantId, 'quantity' => $quantity]]);
    }

    /**
     * @return array{startCountryCode: string, endCountryCode: string, products: list<array{vid: string, quantity: int}>}
     */
    public function toPayload(): array
    {
        if ($this->products === []) {
            throw new InvalidArgumentException('Add at least one product to the freight query.');
        }

        return [
            'startCountryCode' => $this->fromCountryCode,
            'endCountryCode' => $this->toCountryCode,
            'products' => $this->products,
        ];
    }

    private static function countryCode(string $code): string
    {
        $code = strtoupper(trim($code));

        if (preg_match('/^[A-Z]{2}$/', $code) !== 1) {
            throw new InvalidArgumentException(sprintf('Country codes must have two letters, "%s" given.', $code));
        }

        return $code;
    }
}
