<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Support;

use PHPUnit\Framework\TestCase;
use Thayron\CjDropshipping\Exceptions\UnexpectedResponseException;
use Thayron\CjDropshipping\Support\Arr;

final class ArrTest extends TestCase
{
    public function test_reads_scalars_as_typed_values(): void
    {
        $data = ['price' => 58.09, 'weight' => 1580.0, 'count' => '12', 'flag' => 1, 'off' => 'false', 'nested' => ['x']];

        $this->assertSame('58.09', Arr::string($data, 'price'));
        $this->assertSame('1580', Arr::string($data, 'weight'));
        $this->assertNull(Arr::string($data, 'nested'));
        $this->assertNull(Arr::string($data, 'missing'));
        $this->assertSame(12, Arr::int($data, 'count'));
        $this->assertTrue(Arr::bool($data, 'flag'));
        $this->assertFalse(Arr::bool($data, 'off'));
        $this->assertNull(Arr::bool($data, 'missing'));
    }

    public function test_required_string_throws_when_missing(): void
    {
        $this->expectException(UnexpectedResponseException::class);

        Arr::requiredString([], 'pid');
    }

    public function test_strings_accepts_arrays_and_json_encoded_strings(): void
    {
        $this->assertSame(['a.jpg', 'b.jpg'], Arr::strings(['images' => ['a.jpg', '', 'b.jpg']], 'images'));
        $this->assertSame(['a.jpg', 'b.jpg'], Arr::strings(['images' => '["a.jpg","b.jpg"]'], 'images'));
        $this->assertSame(['a.jpg'], Arr::strings(['images' => 'a.jpg'], 'images'));
        $this->assertSame([], Arr::strings(['images' => null], 'images'));
    }

    public function test_records_keeps_only_arrays(): void
    {
        $this->assertSame([['id' => 1]], Arr::records(['items' => [['id' => 1], 'junk', null]], 'items'));
        $this->assertSame([], Arr::records(['items' => null], 'items'));
    }

    public function test_date_from_milliseconds(): void
    {
        $this->assertSame('2025-03-29T03:16:54+00:00', Arr::dateFromMilliseconds(['createAt' => 1743218214000], 'createAt')?->format(DATE_ATOM));
        $this->assertNull(Arr::dateFromMilliseconds([], 'createAt'));
    }

    public function test_ensure_array_throws_for_non_arrays(): void
    {
        $this->assertSame(['a' => 1], Arr::ensureArray(['a' => 1], 'product'));

        $this->expectException(UnexpectedResponseException::class);
        $this->expectExceptionMessage('Unexpected CJdropshipping response for product.');

        Arr::ensureArray(null, 'product');
    }
}
