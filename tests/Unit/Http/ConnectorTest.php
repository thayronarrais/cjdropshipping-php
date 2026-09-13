<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Http;

use Thayron\CjDropshipping\Exceptions\InvalidTokenException;
use Thayron\CjDropshipping\Tests\TestCase;

final class ConnectorTest extends TestCase
{
    public function test_sends_authenticated_get_request(): void
    {
        $this->storeValidToken();
        $this->http->queueSuccess(['ok' => true]);

        $this->assertSame(['ok' => true], $this->connector()->get('product/query', ['pid' => 'p-1']));

        $request = $this->http->lastRequest();
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('stored-access-token', $request->getHeaderLine('CJ-Access-Token'));
        $this->assertSame(['pid' => 'p-1'], self::queryOf($request));
    }

    public function test_sends_authenticated_post_request(): void
    {
        $this->storeValidToken();
        $this->http->queueSuccess(true);

        $this->assertTrue($this->connector()->post('product/addToMyProduct', ['productId' => 'p-1']));

        $this->assertSame(['productId' => 'p-1'], self::jsonBodyOf($this->http->lastRequest()));
    }

    public function test_retries_once_with_new_token_after_invalid_token(): void
    {
        $this->storeValidToken();
        $this->http->queueError(1600001, 'Invalid token')
            ->queueFixture('token')
            ->queueSuccess(['ok' => true]);

        $this->assertSame(['ok' => true], $this->connector()->get('product/query', ['pid' => 'p-1']));

        $this->assertCount(3, $this->http->requests);
        $this->assertSame('fixture-access-token', $this->http->lastRequest()->getHeaderLine('CJ-Access-Token'));
    }

    public function test_throws_when_token_is_still_invalid_after_retry(): void
    {
        $this->storeValidToken();
        $this->http->queueError(1600001)->queueFixture('token')->queueError(1600001);

        $this->expectException(InvalidTokenException::class);

        $this->connector()->get('product/query', ['pid' => 'p-1']);
    }
}
