<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Resources;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestWith;
use Thayron\CjDropshipping\Criteria\FreightQuery;
use Thayron\CjDropshipping\Exceptions\UnexpectedResponseException;
use Thayron\CjDropshipping\Resources\LogisticsResource;
use Thayron\CjDropshipping\Tests\TestCase;

final class LogisticsResourceTest extends TestCase
{
    private LogisticsResource $logistics;

    protected function setUp(): void
    {
        parent::setUp();

        $this->storeValidToken();
        $this->logistics = new LogisticsResource($this->connector());
    }

    public function test_calculates_freight_options(): void
    {
        $this->http->queueSuccess([
            ['logisticName' => 'CJPacket Ordinary', 'logisticPrice' => 5.43, 'logisticPriceCN' => 38.1, 'logisticAging' => '7-12'],
            ['logisticName' => 'USPS+', 'logisticPrice' => '9.10', 'logisticPriceCN' => '63.70', 'logisticAging' => '4-8'],
        ]);

        $options = $this->logistics->freightCalculate(FreightQuery::make('CN', 'GB')->product('v-1'));

        $request = $this->http->lastRequest();
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('/api2.0/v1/logistic/freightCalculate', $request->getUri()->getPath());
        $this->assertSame(['startCountryCode' => 'CN', 'endCountryCode' => 'GB', 'products' => [['vid' => 'v-1', 'quantity' => 1]]], self::jsonBodyOf($request));

        $this->assertCount(2, $options);
        $this->assertSame('CJPacket Ordinary', $options[0]->name);
        $this->assertSame('5.43', $options[0]->priceUsd);
        $this->assertSame('38.1', $options[0]->priceCny);
        $this->assertSame('7-12', $options[0]->aging);
        $this->assertSame('USPS+', $options[1]->name);
        $this->assertSame('9.10', $options[1]->raw()['logisticPrice']);
    }

    public function test_tracking_queries_the_current_endpoint_and_returns_only_parcel_fields(): void
    {
        $this->http->queueSuccess([['trackingNumber' => 'PARCEL-1', 'trackingStatus' => 'Unknown future state',
            'trackingFrom' => 'CN', 'trackingTo' => 'GB', 'privateNote' => 'Private address']]);
        $result = $this->logistics->trackInfo('PARCEL-1');
        $request = $this->http->lastRequest();
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/api2.0/v1/logistic/trackInfo', $request->getUri()->getPath());
        parse_str($request->getUri()->getQuery(), $query);
        $this->assertSame(['trackNumber' => 'PARCEL-1'], $query);
        $this->assertSame('Unknown future state', $result['trackingStatus']);
        $this->assertArrayNotHasKey('privateNote', $result);
        $this->assertNull($result['deliveryTime']);
    }

    public function test_empty_tracking_result_is_distinct_from_delivery(): void
    {
        $this->http->queueSuccess([]);
        $this->assertNull($this->logistics->trackInfo('PARCEL-1'));
    }

    public function test_tracking_rejects_a_different_parcel_identity(): void
    {
        $this->http->queueSuccess([['trackingNumber' => 'PARCEL-OTHER']]);
        $this->expectException(UnexpectedResponseException::class);
        $this->logistics->trackInfo('PARCEL-1');
    }

    #[TestWith([['trackingNumber' => 'PARCEL-1']])]
    #[TestWith([[['trackingNumber' => 'PARCEL-1'], ['trackingNumber' => 'PARCEL-1']]])]
    #[TestWith([[['trackingNumber' => 'PARCEL-1', 'trackingStatus' => ['delivered']]]])]
    #[TestWith([[['trackingNumber' => 'PARCEL-1', 'deliveryTime' => "bad\nvalue"]]])]
    public function test_tracking_rejects_ambiguous_or_malformed_results(array $response): void
    {
        $this->http->queueSuccess($response);
        $this->expectException(UnexpectedResponseException::class);
        $this->logistics->trackInfo('PARCEL-1');
    }

    #[TestWith([''])]
    #[TestWith([' PARCEL-1'])]
    #[TestWith(["PARCEL\n1"])]
    public function test_invalid_tracking_number_is_rejected_before_network_access(string $number): void
    {
        try {
            $this->logistics->trackInfo($number);
            $this->fail('Invalid tracking number was accepted.');
        } catch (InvalidArgumentException) {
            $this->assertSame([], $this->http->requests);
        }
    }

    public function test_skips_options_without_a_name(): void
    {
        $this->http->queueSuccess([['logisticPrice' => 1.0], ['logisticName' => 'Yun Express', 'logisticPrice' => 3]]);

        $options = $this->logistics->freightCalculate(FreightQuery::make('CN', 'US')->product('v-1'));

        $this->assertCount(1, $options);
        $this->assertSame('3', $options[0]->priceUsd);
    }

    public function test_client_exposes_the_logistics_resource(): void
    {
        $client = $this->client();
        $this->assertInstanceOf(LogisticsResource::class, $client->logistics());
        $this->assertSame($client->logistics(), $client->logistics());
    }
}
