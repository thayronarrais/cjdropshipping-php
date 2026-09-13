<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Exceptions;

use RuntimeException;
use Throwable;

class CjException extends RuntimeException
{
    /**
     * @param  array<array-key, mixed>|null  $response  Raw CJ response envelope, when available.
     */
    public function __construct(
        string $message,
        public readonly ?int $errorCode = null,
        public readonly ?string $requestId = null,
        public readonly ?array $response = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
