<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Resources;

use InvalidArgumentException;
use Thayron\CjDropshipping\Criteria\FreightQuery;
use Thayron\CjDropshipping\Data\FreightOption;
use Thayron\CjDropshipping\Exceptions\UnexpectedResponseException;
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

    /**
     * Query one parcel without inferring a local delivery state from supplier text.
     *
     * @return array<string, string|null>|null Null means CJ returned no tracking record.
     */
    public function trackInfo(string $trackingNumber): ?array
    {
        if ($trackingNumber === '' || strlen($trackingNumber) > 200 || trim($trackingNumber) !== $trackingNumber
            || preg_match('/[\x00-\x1F\x7F]/', $trackingNumber)) {
            throw new InvalidArgumentException('A tracking number of at most 200 characters is required.');
        }
        $records = Arr::ensureArray($this->connector->get('logistic/trackInfo', ['trackNumber' => $trackingNumber]), 'tracking information');
        if (! array_is_list($records) || count($records) > 1) {
            throw new UnexpectedResponseException('The tracking response is not a single parcel result.');
        }
        if ($records === []) {
            return null;
        }
        $record = $records[0];
        if (! is_array($record) || ($record['trackingNumber'] ?? null) !== $trackingNumber) {
            throw new UnexpectedResponseException('The tracking response has a different parcel identity.');
        }
        $result = ['trackingNumber' => $trackingNumber];
        foreach (['logisticName', 'trackingFrom', 'trackingTo', 'deliveryDay', 'deliveryTime', 'trackingStatus', 'lastMileCarrier', 'lastTrackNumber'] as $field) {
            $value = $record[$field] ?? null;
            if ($value !== null && (! is_string($value) || strlen($value) > 200 || preg_match('/[\x00-\x1F\x7F]/', $value))) {
                throw new UnexpectedResponseException('The tracking response contains an invalid field.');
            }
            $result[$field] = $value;
        }

        return $result;
    }
}
