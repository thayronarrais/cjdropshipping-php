<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Webhooks;

enum WebhookType: string
{
    case Product = 'PRODUCT';
    case Variant = 'VARIANT';
    case Stock = 'STOCK';
    case Order = 'ORDER';
    case OrderSplit = 'ORDERSPLIT';
    case SourcingCreate = 'SOURCINGCREATE';
    case Logistic = 'LOGISTIC';
    case Makeup = 'MAKEUP';
    case PrivateOrder = 'PRIVATE_ORDER';
}
