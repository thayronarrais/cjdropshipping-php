<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Enums;

enum ProductFeature: string
{
    case Description = 'enable_description';
    case Category = 'enable_category';
    case Combine = 'enable_combine';
    case Video = 'enable_video';
}
