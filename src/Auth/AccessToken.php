<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Auth;

use DateTimeImmutable;
use Exception;
use Thayron\CjDropshipping\Exceptions\UnexpectedResponseException;

final readonly class AccessToken
{
    public function __construct(
        public string $accessToken,
        public DateTimeImmutable $accessTokenExpiresAt,
        public string $refreshToken,
        public DateTimeImmutable $refreshTokenExpiresAt,
        public ?string $openId = null,
    ) {
    }

    /**
     * Build a token from the `data` of getAccessToken / refreshAccessToken.
     */
    public static function fromApiResponse(mixed $data, ?string $fallbackOpenId = null): self
    {
        if (! is_array($data)) {
            throw new UnexpectedResponseException('The CJdropshipping token response is not an object.');
        }

        return new self(
            self::requiredString($data, 'accessToken'),
            self::requiredDate($data, 'accessTokenExpiryDate'),
            self::requiredString($data, 'refreshToken'),
            self::requiredDate($data, 'refreshTokenExpiryDate'),
            isset($data['openId']) && is_scalar($data['openId']) ? (string) $data['openId'] : $fallbackOpenId,
        );
    }

    /**
     * @param  array<array-key, mixed>  $data  Output of toArray().
     */
    public static function fromArray(array $data): self
    {
        return new self(
            self::requiredString($data, 'accessToken'),
            self::requiredDate($data, 'accessTokenExpiresAt'),
            self::requiredString($data, 'refreshToken'),
            self::requiredDate($data, 'refreshTokenExpiresAt'),
            isset($data['openId']) && is_string($data['openId']) ? $data['openId'] : null,
        );
    }

    /**
     * @return array{accessToken: string, accessTokenExpiresAt: string, refreshToken: string, refreshTokenExpiresAt: string, openId: string|null}
     */
    public function toArray(): array
    {
        return [
            'accessToken' => $this->accessToken,
            'accessTokenExpiresAt' => $this->accessTokenExpiresAt->format(DATE_ATOM),
            'refreshToken' => $this->refreshToken,
            'refreshTokenExpiresAt' => $this->refreshTokenExpiresAt->format(DATE_ATOM),
            'openId' => $this->openId,
        ];
    }

    public function isAccessTokenExpiringSoon(DateTimeImmutable $now, int $thresholdSeconds = 86400): bool
    {
        return $this->accessTokenExpiresAt->getTimestamp() - $now->getTimestamp() < $thresholdSeconds;
    }

    public function isRefreshTokenExpired(DateTimeImmutable $now): bool
    {
        return $this->refreshTokenExpiresAt <= $now;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function requiredString(array $data, string $key): string
    {
        if (! isset($data[$key]) || ! is_string($data[$key]) || $data[$key] === '') {
            throw new UnexpectedResponseException("The CJdropshipping token data is missing [{$key}].");
        }

        return $data[$key];
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function requiredDate(array $data, string $key): DateTimeImmutable
    {
        $value = self::requiredString($data, $key);

        try {
            return new DateTimeImmutable($value);
        } catch (Exception $exception) {
            throw new UnexpectedResponseException("The CJdropshipping token data has an invalid [{$key}].", previous: $exception);
        }
    }
}
