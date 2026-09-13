<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Http;

final class NativeSleeper implements Sleeper
{
    public function sleep(int $milliseconds): void
    {
        if ($milliseconds > 0) {
            usleep($milliseconds * 1000);
        }
    }
}
