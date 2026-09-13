<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Resources;

use Thayron\CjDropshipping\Criteria\FreightQuery;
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
