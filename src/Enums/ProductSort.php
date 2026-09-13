<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Enums;

enum ProductSort: int
{
    case BestMatch = 0;
    case ListingCount = 1;
    case Price = 2;
    case CreatedAt = 3;
    case Inventory = 4;
}
