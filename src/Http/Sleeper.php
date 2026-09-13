<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Http;

interface Sleeper
{
    public function sleep(int $milliseconds): void;
}
