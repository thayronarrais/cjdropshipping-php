<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Resources;

use Thayron\CjDropshipping\Criteria\FreightQuery;
use Thayron\CjDropshipping\Data\FreightOption;
use Thayron\CjDropshipping\Http\Connector;
use Thayron\CjDropshipping\Support\Arr;

final class LogisticsResource
{
    public function __construct(private readonly Connector $connector) {}

    /**
     * Shipping methods and costs for the given variants. Costs 10 CJ quota points per call.
     *
     * @return list<FreightOption>
     */
    public function freightCalculate(FreightQuery $query): array
    {
        $payload = $query->toPayload();

        return FreightOption::collect(Arr::ensureArray($this->connector->post('logistic/freightCalculate', $payload), 'freight calculation'));
    }
}
