<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Thayron\CjDropshipping\Exceptions\ApiException;
use Thayron\CjDropshipping\Exceptions\AuthenticationException;
use Thayron\CjDropshipping\Exceptions\InvalidTokenException;
use Thayron\CjDropshipping\Exceptions\NotFoundException;
use Thayron\CjDropshipping\Exceptions\QuotaExceededException;
use Thayron\CjDropshipping\Exceptions\RateLimitException;
use Thayron\CjDropshipping\Exceptions\ServerException;
use Thayron\CjDropshipping\Exceptions\ValidationException;
use Thayron\CjDropshipping\Http\ErrorMapper;

final class ErrorMapperTest extends TestCase
{
    /**
     * @return array<string, array{int, int, bool, class-string}>
     */
    public static function errorCodes(): array
    {
        return [
            'invalid token on authenticated call' => [200, 1600001, true, InvalidTokenException::class],
            'empty token on authenticated call' => [200, 1600002, true, InvalidTokenException::class],
            'invalid platform token' => [200, 1600031, true, InvalidTokenException::class],
            'invalid api key on auth call' => [200, 1600001, false, AuthenticationException::class],
            'invalid refresh token' => [200, 1600003, false, AuthenticationException::class],
            'authorization failed' => [200, 1600005, false, AuthenticationException::class],
            'user not found' => [200, 1601000, false, AuthenticationException::class],
            'qps exceeded' => [200, 1600200, true, RateLimitException::class],
            'daily quota' => [200, 1600201, true, QuotaExceededException::class],
            'daily points' => [200, 16900500, true, QuotaExceededException::class],
            'param error' => [200, 1600300, true, ValidationException::class],
            'invalid json' => [200, 16900205, true, ValidationException::class],
            'required param empty' => [200, 16900403, true, ValidationException::class],
            'system busy' => [200, 1600000, true, ServerException::class],
            'read timeout' => [200, 1600301, true, ServerException::class],
            'interface not found' => [200, 1600101, true, NotFoundException::class],
            'variant not found' => [200, 1602000, true, NotFoundException::class],
            'product not found' => [200, 1602001, true, NotFoundException::class],
            'product removed' => [200, 1602002, true, NotFoundException::class],
            'order not found' => [200, 1603100, true, NotFoundException::class],
            'insufficient balance' => [200, 1604000, true, ApiException::class],
        ];
    }

    /**
     * @param class-string $expected
     */
    #[DataProvider('errorCodes')]
    public function test_maps_cj_error_codes(int $httpStatus, int $code, bool $authenticated, string $expected): void
    {
        $exception = (new ErrorMapper())->map($httpStatus, [
            'code' => $code,
            'result' => false,
            'message' => 'Something failed',
            'data' => null,
            'requestId' => 'req-123',
        ], $authenticated);

        $this->assertInstanceOf($expected, $exception);
        $this->assertSame($code, $exception->errorCode);
        $this->assertSame('req-123', $exception->requestId);
        $this->assertSame("CJdropshipping API error {$code}: Something failed", $exception->getMessage());
    }

    public function test_maps_http_status_when_body_has_no_code(): void
    {
        $mapper = new ErrorMapper();

        $this->assertInstanceOf(RateLimitException::class, $mapper->map(429, null, true));
        $this->assertInstanceOf(ServerException::class, $mapper->map(502, null, true));
        $this->assertInstanceOf(ApiException::class, $mapper->map(404, null, true));
        $this->assertSame('CJdropshipping API error: HTTP 502', $mapper->map(502, null, true)->getMessage());
    }

    public function test_unknown_code_with_server_status_is_a_server_error(): void
    {
        $exception = (new ErrorMapper())->map(503, ['code' => 999, 'message' => 'Down'], true);

        $this->assertInstanceOf(ServerException::class, $exception);
    }
}
