<?php

declare(strict_types=1);

namespace Thayron\CjDropshipping\Tests\Unit\Auth;

use DateTimeImmutable;
use Thayron\CjDropshipping\Auth\AccessToken;
use Thayron\CjDropshipping\Exceptions\UnexpectedResponseException;
use Thayron\CjDropshipping\Tests\TestCase;

final class AccessTokenTest extends TestCase
{
    public function test_builds_from_api_response(): void
    {
        $token = AccessToken::fromApiResponse(self::fixtureData('token'));

        $this->assertSame('fixture-access-token', $token->accessToken);
        $this->assertSame('fixture-refresh-token', $token->refreshToken);
        $this->assertSame('123456789', $token->openId);
        $this->assertSame('2026-09-28T12:00:00+08:00', $token->accessTokenExpiresAt->format(DATE_ATOM));
        $this->assertSame('2027-03-12T12:00:00+08:00', $token->refreshTokenExpiresAt->format(DATE_ATOM));
    }

    public function test_uses_fallback_open_id_when_response_has_none(): void
    {
        $data = self::fixtureData('token');
        unset($data['openId']);

        $this->assertSame('987', AccessToken::fromApiResponse($data, '987')->openId);
    }

    public function test_rejects_response_without_access_token(): void
    {
        $data = self::fixtureData('token');
        unset($data['accessToken']);

        $this->expectException(UnexpectedResponseException::class);

        AccessToken::fromApiResponse($data);
    }

    public function test_rejects_non_array_response(): void
    {
        $this->expectException(UnexpectedResponseException::class);

        AccessToken::fromApiResponse(null);
    }

    public function test_detects_access_token_expiring_soon(): void
    {
        $token = new AccessToken('a', new DateTimeImmutable('2026-09-14T06:00:00+00:00'), 'r', new DateTimeImmutable('2027-01-01T00:00:00+00:00'));

        $this->assertTrue($token->isAccessTokenExpiringSoon(new DateTimeImmutable('2026-09-13T12:00:00+00:00')));
        $this->assertFalse($token->isAccessTokenExpiringSoon(new DateTimeImmutable('2026-09-12T12:00:00+00:00')));
    }

    public function test_detects_expired_refresh_token(): void
    {
        $token = new AccessToken('a', new DateTimeImmutable('2026-09-01T00:00:00+00:00'), 'r', new DateTimeImmutable('2026-09-10T00:00:00+00:00'));

        $this->assertTrue($token->isRefreshTokenExpired(new DateTimeImmutable('2026-09-13T12:00:00+00:00')));
        $this->assertFalse($token->isRefreshTokenExpired(new DateTimeImmutable('2026-09-09T12:00:00+00:00')));
    }

    public function test_round_trips_through_array(): void
    {
        $token = AccessToken::fromApiResponse(self::fixtureData('token'));

        $this->assertEquals($token, AccessToken::fromArray($token->toArray()));
    }
}
