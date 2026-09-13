<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Criteria;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Thayron\CjDropshipping\Criteria\FreightQuery;

final class FreightQueryTest extends TestCase
{
    public function test_builds_the_payload(): void
    {
        $query = FreightQuery::make('cn', 'gb')->product('v-1')->product('v-2', 3);

        $this->assertSame([
            'startCountryCode' => 'CN',
            'endCountryCode' => 'GB',
            'products' => [['vid' => 'v-1', 'quantity' => 1], ['vid' => 'v-2', 'quantity' => 3]],
        ], $query->toPayload());
    }

    public function test_is_immutable(): void
    {
        $base = FreightQuery::make('CN', 'GB');
        $base->product('v-1');

        $this->expectException(InvalidArgumentException::class);
        $base->toPayload();
    }

    public function test_rejects_invalid_country_codes(): void
    {
        $this->expectException(InvalidArgumentException::class);

        FreightQuery::make('China', 'GB');
    }

    public function test_rejects_non_positive_quantities(): void
    {
        $this->expectException(InvalidArgumentException::class);

        FreightQuery::make('CN', 'GB')->product('v-1', 0);
    }
}
