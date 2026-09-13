<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping;

use InvalidArgumentException;

final readonly class Config
{
    public const DEFAULT_BASE_URI = 'https://developers.cjdropshipping.com/api2.0/v1/';

    public function __construct(
        #[\SensitiveParameter] public string $apiKey,
        public string $baseUri = self::DEFAULT_BASE_URI,
        public float $timeout = 30.0,
        public int $maxRetries = 2,
        public int $retryBaseDelayMs = 1000,
    ) {
        if ($apiKey === '') {
            throw new InvalidArgumentException('The CJdropshipping API key cannot be empty.');
        }

        if ($maxRetries < 0 || $retryBaseDelayMs < 0) {
            throw new InvalidArgumentException('Retry settings cannot be negative.');
        }

        if ($timeout <= 0) {
            throw new InvalidArgumentException('The CJdropshipping request timeout must be greater than zero.');
        }

        if (! str_starts_with($baseUri, 'https://')) {
            throw new InvalidArgumentException('The CJdropshipping base URI must use https://.');
        }
    }
}
