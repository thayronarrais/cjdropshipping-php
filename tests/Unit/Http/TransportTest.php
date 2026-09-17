<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Http;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use PHPUnit\Framework\Attributes\TestWith;
use Thayron\CjDropshipping\Exceptions\ApiException;
use Thayron\CjDropshipping\Exceptions\InvalidTokenException;
use Thayron\CjDropshipping\Exceptions\QuotaExceededException;
use Thayron\CjDropshipping\Exceptions\RateLimitException;
use Thayron\CjDropshipping\Exceptions\ServerException;
use Thayron\CjDropshipping\Exceptions\TransportException;
use Thayron\CjDropshipping\Exceptions\ValidationException;
use Thayron\CjDropshipping\Tests\TestCase;

final class TransportTest extends TestCase
{
    public function test_strict_success_accepts_an_explicit_null_payment_receipt(): void
    {
        $this->http->queueSuccess(null);

        $this->assertNull($this->transport()->send('POST', 'shopping/pay/payBalance', body: ['orderId' => 'fixture-order'], requireSuccessEnvelope: true));
        $this->assertCount(1, $this->http->requests);
    }

    #[TestWith(['{}'])]
    #[TestWith(['{"code":200,"result":true}'])]
    #[TestWith(['{"code":200,"result":false,"data":null}'])]
    #[TestWith(['{"code":200.5,"result":true,"data":null}'])]
    #[TestWith(['{"result":true,"data":null}'])]
    public function test_strict_success_rejects_incomplete_or_contradictory_receipts_without_repeating_post(string $body): void
    {
        $this->http->queueRaw($body)->queueSuccess(null);

        try {
            $this->transport()->send('POST', 'shopping/pay/payBalance', body: ['orderId' => 'fixture-order'], requireSuccessEnvelope: true);
            $this->fail('A payment receipt must explicitly confirm success.');
        } catch (TransportException) {
            $this->assertCount(1, $this->http->requests);
            $this->assertSame([], $this->sleeper->sleeps);
        }
    }

    public function test_preserves_numeric_lexemes_without_changing_strings_integer_flags_or_nested_values(): void
    {
        $this->http->queueRaw('{"code":200,"data":{"amount":9007199254740991.01,"zero":0.00,"negative":-0.01,"exponent":1e2,"overflow":9223372036854775808,"isSandbox":1,"text":"price 4.25 and \\"quote\\"","nested":[4.250, true, null]}}');

        $this->assertSame(['amount' => '9007199254740991.01', 'zero' => '0.00', 'negative' => '-0.01', 'exponent' => '1e2',
            'overflow' => '9223372036854775808', 'isSandbox' => 1, 'text' => 'price 4.25 and "quote"', 'nested' => ['4.250', true, null]],
            $this->transport()->send('GET', 'shopping/order/getOrderDetail', preserveDecimals: true));
        $this->assertCount(1, $this->http->requests);
    }

    public function test_decimal_preservation_is_opt_in(): void
    {
        $this->http->queueRaw('{"code":200,"data":{"amount":4.25}}');

        $this->assertSame(['amount' => 4.25], $this->transport()->send('GET', 'shopping/order/getOrderDetail'));
    }

    public function test_decimal_preservation_does_not_repair_invalid_json(): void
    {
        $this->http->queueRaw('{"code":200,"data":{"amount":04.25}}');

        $this->expectException(TransportException::class);
        $this->transport($this->config(maxRetries: 0))->send('GET', 'shopping/order/getOrderDetail', preserveDecimals: true);
    }

    #[TestWith(['POST', 'shopping/order/createOrderV2', 1600000, ServerException::class])]
    #[TestWith(['POST', 'shopping/order/createOrderV2', 1600200, RateLimitException::class])]
    #[TestWith(['PATCH', 'shopping/order/confirmOrder', 1600000, ServerException::class])]
    #[TestWith(['PATCH', 'shopping/order/confirmOrder', 1600200, RateLimitException::class])]
    #[TestWith(['DELETE', 'shopping/order/deleteOrder', 1600000, ServerException::class])]
    #[TestWith(['DELETE', 'shopping/order/deleteOrder', 1600200, RateLimitException::class])]
    public function test_does_not_repeat_writes_after_server_or_rate_limit_errors(string $method, string $path, int $code, string $expected): void
    {
        $this->http->queueError($code)->queueSuccess('would duplicate a write');

        try {
            $this->transport()->send($method, $path, body: ['orderId' => 'fixture-order'], accessToken: 'fixture-token');
            $this->fail('Expected the original failure without a repeated write.');
        } catch (RateLimitException|ServerException $exception) {
            $this->assertInstanceOf($expected, $exception);
            $this->assertCount(1, $this->http->requests);
            $this->assertSame([], $this->sleeper->sleeps);
        }
    }

    public function test_returns_envelope_data_on_success(): void
    {
        $this->http->queueSuccess(['id' => 'abc']);

        $this->assertSame(['id' => 'abc'], $this->transport()->send('GET', 'product/query', ['pid' => 'abc'], accessToken: 'token-1'));
    }

    public function test_accepts_envelope_without_code(): void
    {
        $this->http->queueJson(['success' => true, 'data' => [1, 2]]);

        $this->assertSame([1, 2], $this->transport()->send('GET', 'product/getCategory', accessToken: 'token-1'));
    }

    public function test_accepts_code_zero_when_success_flag_is_true(): void
    {
        $this->http->queueJson(['success' => true, 'code' => 0, 'data' => [['areaId' => 1]]]);

        $this->assertSame([['areaId' => 1]], $this->transport()->send('GET', 'product/globalWarehouseList', accessToken: 'token-1'));
    }

    public function test_accepts_code_zero_when_result_flag_is_true(): void
    {
        $this->http->queueJson(['result' => true, 'code' => 0, 'data' => 'ok']);

        $this->assertSame('ok', $this->transport()->send('GET', 'product/getCategory', accessToken: 'token-1'));
    }

    public function test_code_zero_without_success_flag_is_an_error(): void
    {
        $this->http->queueJson(['success' => false, 'code' => 0, 'message' => 'Nope']);

        $this->expectException(ApiException::class);

        $this->transport($this->config(maxRetries: 0))->send('GET', 'product/getCategory', accessToken: 'token-1');
    }

    public function test_builds_get_request_with_query_and_token_header(): void
    {
        $this->http->queueSuccess([]);

        $this->transport()->send('get', '/product/listV2', [
            'keyWord' => 'yoga mat',
            'page' => 2,
            'categoryId' => null,
            'isWarehouse' => true,
            'features' => ['enable_description', 'enable_category'],
        ], accessToken: 'token-1');

        $request = $this->http->lastRequest();
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame(
            'https://developers.cjdropshipping.com/api2.0/v1/product/listV2?keyWord=yoga%20mat&page=2&isWarehouse=true&features=enable_description%2Cenable_category',
            (string) $request->getUri(),
        );
        $this->assertSame('token-1', $request->getHeaderLine('CJ-Access-Token'));
        $this->assertSame('application/json', $request->getHeaderLine('Accept'));
    }

    public function test_builds_post_request_with_json_body_without_token(): void
    {
        $this->http->queueSuccess(true);

        $this->transport()->send('POST', 'authentication/getAccessToken', body: ['apiKey' => 'key']);

        $request = $this->http->lastRequest();
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));
        $this->assertSame('{"apiKey":"key"}', (string) $request->getBody());
        $this->assertFalse($request->hasHeader('CJ-Access-Token'));
    }

    public function test_sends_empty_object_for_empty_body(): void
    {
        $this->http->queueSuccess(true);

        $this->transport()->send('POST', 'authentication/logout', body: [], accessToken: 'token-1');

        $this->assertSame('{}', (string) $this->http->lastRequest()->getBody());
    }

    public function test_maps_failed_envelope_to_exception_with_request_id(): void
    {
        $this->http->queueError(1600001, 'Invalid token');

        try {
            $this->transport()->send('GET', 'product/query', accessToken: 'token-1');
            $this->fail('Expected InvalidTokenException.');
        } catch (InvalidTokenException $exception) {
            $this->assertSame(1600001, $exception->errorCode);
            $this->assertSame('test-request-id', $exception->requestId);
        }
    }

    public function test_retries_rate_limited_requests_with_exponential_backoff(): void
    {
        $this->http->queueError(1600200, 'Too many requests')
            ->queueJson([], 429)
            ->queueSuccess('ok');

        $this->assertSame('ok', $this->transport()->send('GET', 'product/getCategory', accessToken: 'token-1'));

        $this->assertCount(3, $this->http->requests);
        $this->assertCount(2, $this->sleeper->sleeps);
        $this->assertGreaterThanOrEqual(1000, $this->sleeper->sleeps[0]);
        $this->assertLessThanOrEqual(2000, $this->sleeper->sleeps[0]);
        $this->assertGreaterThanOrEqual(2000, $this->sleeper->sleeps[1]);
        $this->assertLessThanOrEqual(3000, $this->sleeper->sleeps[1]);
    }

    public function test_gives_up_after_max_retries(): void
    {
        $this->http->queueError(1600000)->queueError(1600000)->queueError(1600000);

        try {
            $this->transport()->send('GET', 'product/getCategory', accessToken: 'token-1');
            $this->fail('Expected ServerException.');
        } catch (ServerException) {
            $this->assertCount(3, $this->http->requests);
        }
    }

    public function test_retries_network_errors(): void
    {
        $this->http->queueException(new ConnectException('Connection timed out', new Request('GET', '/')))
            ->queueSuccess('ok');

        $this->assertSame('ok', $this->transport()->send('GET', 'product/getCategory', accessToken: 'token-1'));
    }

    public function test_wraps_network_errors(): void
    {
        $this->http->queueException(new ConnectException('Connection timed out', new Request('GET', '/')));

        $this->expectException(TransportException::class);

        $this->transport($this->config(maxRetries: 0))->send('GET', 'product/getCategory', accessToken: 'token-1');
    }

    public function test_does_not_retry_network_errors_for_non_idempotent_methods(): void
    {
        $this->http->queueException(new ConnectException('Connection timed out', new Request('POST', '/')))
            ->queueSuccess('ok');

        try {
            $this->transport()->send('POST', 'product/addToMyProduct', body: ['productId' => 'p-1'], accessToken: 'token-1');
            $this->fail('Expected TransportException.');
        } catch (TransportException) {
            $this->assertCount(1, $this->http->requests);
            $this->assertSame([], $this->sleeper->sleeps);
        }
    }

    public function test_does_not_retry_quota_errors(): void
    {
        $this->http->queueError(1600201);

        try {
            $this->transport()->send('GET', 'product/getCategory', accessToken: 'token-1');
            $this->fail('Expected QuotaExceededException.');
        } catch (QuotaExceededException) {
            $this->assertCount(1, $this->http->requests);
            $this->assertSame([], $this->sleeper->sleeps);
        }
    }

    public function test_does_not_retry_validation_errors(): void
    {
        $this->http->queueError(1600300);

        try {
            $this->transport()->send('GET', 'product/getCategory', accessToken: 'token-1');
            $this->fail('Expected ValidationException.');
        } catch (ValidationException) {
            $this->assertCount(1, $this->http->requests);
        }
    }

    public function test_invalid_json_is_a_transport_error(): void
    {
        $this->http->queueRaw('<html>gateway</html>');

        $this->expectException(TransportException::class);

        $this->transport($this->config(maxRetries: 0))->send('GET', 'product/getCategory', accessToken: 'token-1');
    }

    public function test_http_error_without_json_uses_status(): void
    {
        $this->http->queueRaw('Too Many Requests', 429);

        $this->expectException(RateLimitException::class);

        $this->transport($this->config(maxRetries: 0))->send('GET', 'product/getCategory', accessToken: 'token-1');
    }
}
