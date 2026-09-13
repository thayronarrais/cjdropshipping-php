<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Enums;

/**
 * Topics required by webhook/set (the API rejects payloads missing any of them).
 */
enum WebhookTopic: string
{
    case Product = 'product';
    case Stock = 'stock';
    case Order = 'order';
    case Logistics = 'logistics';
}
