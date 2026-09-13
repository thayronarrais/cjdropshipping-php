<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Support;

use Thayron\CjDropshipping\Http\Sleeper;

final class FakeSleeper implements Sleeper
{
    /** @var list<int> */
    public array $sleeps = [];

    public function sleep(int $milliseconds): void
    {
        $this->sleeps[] = $milliseconds;
    }
}
