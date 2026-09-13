<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Support;

use DateTimeImmutable;
use Thayron\CjDropshipping\Exceptions\UnexpectedResponseException;

/**
 * Typed, tolerant readers for decoded CJ payloads.
 */
final class Arr
{
    /**
     * @return array<array-key, mixed>
     */
    public static function ensureArray(mixed $value, string $context): array
    {
        if (! is_array($value)) {
            throw new UnexpectedResponseException("Unexpected CJdropshipping response for {$context}.");
        }

        return $value;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function string(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_scalar($value) && ! is_bool($value) ? (string) $value : null;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function requiredString(array $data, string $key): string
    {
        $value = self::string($data, $key);

        if ($value === null || $value === '') {
            throw new UnexpectedResponseException("The CJdropshipping response is missing [{$key}].");
        }

        return $value;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function int(array $data, string $key): ?int
    {
        $value = $data[$key] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function bool(array $data, string $key): ?bool
    {
        $value = $data[$key] ?? null;

        return match (true) {
            is_bool($value) => $value,
            $value === 1, $value === '1', $value === 'true' => true,
            $value === 0, $value === '0', $value === 'false' => false,
            default => null,
        };
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return list<array<array-key, mixed>>
     */
    public static function records(array $data, string $key): array
    {
        $value = $data[$key] ?? null;

        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, is_array(...)));
    }

    /**
     * Read a list of strings that CJ may send as an array or as a JSON-encoded string.
     *
     * @param  array<array-key, mixed>  $data
     * @return list<string>
     */
    public static function strings(array $data, string $key): array
    {
        $value = $data[$key] ?? null;

        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [$value];
        }

        if (! is_array($value)) {
            return [];
        }

        $strings = [];

        foreach ($value as $item) {
            if (is_scalar($item) && ! is_bool($item) && (string) $item !== '') {
                $strings[] = (string) $item;
            }
        }

        return $strings;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function dateFromMilliseconds(array $data, string $key): ?DateTimeImmutable
    {
        $milliseconds = self::int($data, $key);

        if ($milliseconds === null) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('U', (string) intdiv($milliseconds, 1000));

        return $date === false ? null : $date;
    }
}
