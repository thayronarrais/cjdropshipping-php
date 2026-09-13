<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Http;

use Thayron\CjDropshipping\Exceptions\ApiException;
use Thayron\CjDropshipping\Exceptions\AuthenticationException;
use Thayron\CjDropshipping\Exceptions\CjException;
use Thayron\CjDropshipping\Exceptions\InvalidTokenException;
use Thayron\CjDropshipping\Exceptions\NotFoundException;
use Thayron\CjDropshipping\Exceptions\QuotaExceededException;
use Thayron\CjDropshipping\Exceptions\RateLimitException;
use Thayron\CjDropshipping\Exceptions\ServerException;
use Thayron\CjDropshipping\Exceptions\ValidationException;

final class ErrorMapper
{
    private const INVALID_TOKEN_CODES = [1600001, 1600002, 1600031];

    private const AUTHENTICATION_CODES = [
        1600003, 1600004, 1600005, 1600006, 1600007, 1600008, 1600009,
        1600010, 1600011, 1600012, 1600013, 1600030, 1601000,
    ];

    private const RATE_LIMIT_CODES = [1600200];

    private const QUOTA_CODES = [1600201, 16900500];

    private const VALIDATION_CODES = [1600300, 16900202, 16900203, 16900204, 16900205, 16900403];

    private const SERVER_CODES = [1600000, 1600301];

    private const NOT_FOUND_CODES = [1600101, 1602000, 1602001, 1602002, 1602003, 1603100];

    /**
     * Build the exception for a failed CJ response.
     *
     * @param  array<array-key, mixed>|null  $envelope
     */
    public function map(int $httpStatus, ?array $envelope, bool $authenticated): CjException
    {
        $code = isset($envelope['code']) && is_numeric($envelope['code']) ? (int) $envelope['code'] : null;
        $requestId = isset($envelope['requestId']) && is_string($envelope['requestId']) ? $envelope['requestId'] : null;
        $apiMessage = isset($envelope['message']) && is_string($envelope['message']) && $envelope['message'] !== ''
            ? $envelope['message']
            : "HTTP {$httpStatus}";

        $message = $code !== null
            ? "CJdropshipping API error {$code}: {$apiMessage}"
            : "CJdropshipping API error: {$apiMessage}";

        $class = ($code !== null ? $this->classForCode($code, $authenticated) : null)
            ?? $this->classForHttpStatus($httpStatus);

        return new $class($message, $code, $requestId, $envelope);
    }

    /**
     * @return class-string<CjException>|null
     */
    private function classForCode(int $code, bool $authenticated): ?string
    {
        return match (true) {
            in_array($code, self::INVALID_TOKEN_CODES, true) => $authenticated
                ? InvalidTokenException::class
                : AuthenticationException::class,
            in_array($code, self::AUTHENTICATION_CODES, true) => AuthenticationException::class,
            in_array($code, self::RATE_LIMIT_CODES, true) => RateLimitException::class,
            in_array($code, self::QUOTA_CODES, true) => QuotaExceededException::class,
            in_array($code, self::VALIDATION_CODES, true) => ValidationException::class,
            in_array($code, self::SERVER_CODES, true) => ServerException::class,
            in_array($code, self::NOT_FOUND_CODES, true) => NotFoundException::class,
            default => null,
        };
    }

    /**
     * @return class-string<CjException>
     */
    private function classForHttpStatus(int $httpStatus): string
    {
        return match (true) {
            $httpStatus === 429 => RateLimitException::class,
            $httpStatus >= 500 => ServerException::class,
            default => ApiException::class,
        };
    }
}
